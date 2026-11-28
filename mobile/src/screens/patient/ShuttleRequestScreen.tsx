import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { ActivityIndicator, Alert, Modal, Pressable, ScrollView, StyleSheet, Switch, Text, TextInput, View } from 'react-native';
import { useFocusEffect } from '@react-navigation/native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { Feather, Ionicons } from '@expo/vector-icons';
import * as Location from 'expo-location';
import AsyncStorage from '@react-native-async-storage/async-storage';
import { api, apiErrorMessage } from '../../api/client';
import { RideQuote, VehicleType } from '../../api/types';
import { fetchActiveRide, RideLike } from '../../services/activeRide';
import { getSuggestions, PlaceKind, savePlace, Suggestion, suggestionIcon } from '../../services/places';
import { PaButton } from '../../components/pa';
import AddressAutocomplete, { GeoPoint, reverseGeocode } from '../../components/AddressAutocomplete';
import RideMap from '../../components/RideMap';
import { DatePickerSheet } from '../../components/DatePickerSheet';
import { pa, paFonts } from '../../theme';
import SuccessModal from '../../components/SuccessModal';
import WidgetHost from '../../widgets/WidgetHost';
import { PaymentSheet } from '../../components/payments';

/** Upfront ride payment block from the API (RideResource.payment). */
type RidePayment = { required: boolean; state: string; amount: number; pay_by: string | null };
const ridePayment = (r: unknown): RidePayment | null => ((r as { payment?: RidePayment } | null)?.payment ?? null);

const VEHICLE_LABELS: Record<VehicleType, { label: string; sub: string; icon: keyof typeof Ionicons.glyphMap }> = {
  sedan: { label: 'Standard', sub: 'Sedan, 1–3 seats', icon: 'car-outline' },
  suv: { label: 'Comfort', sub: 'SUV, extra legroom', icon: 'car-sport-outline' },
  van: { label: 'Van', sub: 'Larger group transfer', icon: 'bus-outline' },
  wheelchair_accessible: { label: 'Wheelchair', sub: 'Ramp and restraints', icon: 'accessibility-outline' },
  stretcher: { label: 'Stretcher', sub: 'Non-emergency transfer', icon: 'bed-outline' },
};

const LAST_VEHICLE_KEY = 'pa.shuttle.lastVehicle';

/** Pickup times offered for "Later": every 15 min, 05:00–21:45. */
const TIMES = Array.from({ length: 68 }, (_, i) => {
  const m = 5 * 60 + i * 15;
  return `${String(Math.floor(m / 60)).padStart(2, '0')}:${String(m % 60).padStart(2, '0')}`;
});

function ymd(d: Date) {
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

/**
 * Book a shuttle. Uber-style touches:
 *  - "Where to?" list: next appointment's practice, Home / Work / saved places,
 *    my practices + pharmacy, recent places (tap to fill; ☆ to save);
 *  - pickup filled from GPS when location is already allowed;
 *  - prices appear as soon as both ends are set, and the chosen price is locked;
 *  - Now / Later (scheduled pickup), a note for the driver, return leg;
 *  - last vehicle remembered; "Ride again" / appointment links pre-fill it.
 */
export default function ShuttleRequestScreen({ navigation, route }: any) {
  const insets = useSafeAreaInsets();
  const scrollRef = useRef<ScrollView>(null);
  const sheetY = useRef(0);
  const fieldY = useRef<{ pickup: number; dropoff: number }>({ pickup: 0, dropoff: 0 });
  const redirectedFor = useRef<number | null>(null);
  const [activeRide, setActiveRide] = useState<RideLike | null>(null);
  const [pickup, setPickup] = useState('');
  const [dropoff, setDropoff] = useState<string>(route?.params?.to ?? '');
  const [pickupCoords, setPickupCoords] = useState<GeoPoint | null>(null);
  const [dropoffCoords, setDropoffCoords] = useState<GeoPoint | null>(paramPoint(route?.params?.toLat, route?.params?.toLng));
  const [appointmentId, setAppointmentId] = useState<number | null>(numOrNull(route?.params?.appointmentId));
  const [quotes, setQuotes] = useState<RideQuote[]>([]);
  const [quoteError, setQuoteError] = useState<string | null>(null);
  const [vehicleType, setVehicleType] = useState<VehicleType>('sedan');
  const [waitAndReturn, setWaitAndReturn] = useState(false);
  const [notes, setNotes] = useState('');
  const [when, setWhen] = useState<'now' | 'later'>('now');
  const [laterDate, setLaterDate] = useState<string>(ymd(new Date()));
  const [laterTime, setLaterTime] = useState<string | null>(null);
  const [dateOpen, setDateOpen] = useState(false);
  const [loadingQuotes, setLoadingQuotes] = useState(false);
  const [requesting, setRequesting] = useState(false);
  const [requested, setRequested] = useState<{ id: number; fare: number | null; at: string | null } | null>(null);
  const [payRide, setPayRide] = useState<{ id: number; amount: number; fare: number | null } | null>(null);
  const [cancellingUnpaid, setCancellingUnpaid] = useState(false);
  const [suggestions, setSuggestions] = useState<Suggestion[]>([]);
  const [saveFor, setSaveFor] = useState<Suggestion | null>(null);
  const gpsTried = useRef(false);
  const quoteSeq = useRef(0);

  function resetForm() {
    setPickup('');
    setPickupCoords(null);
    setDropoff('');
    setDropoffCoords(null);
    setAppointmentId(null);
    setQuotes([]);
    setNotes('');
    setWhen('now');
    setLaterTime(null);
    setWaitAndReturn(false);
  }

  // Only a TRULY active ride (server is_active / non-terminal and not stale)
  // counts: a long-finished or cancelled ride must never hijack this screen.
  const hadActive = useRef(false);
  const checkActive = useCallback(async () => {
    let ride: RideLike | null = null;
    try {
      ride = await fetchActiveRide();
    } catch {
      return; // offline: keep showing the form
    }
    if (hadActive.current && !ride) resetForm();
    hadActive.current = !!ride;
    setActiveRide(ride);
  }, []);

  const loadSuggestions = useCallback((fresh = false) => {
    getSuggestions(fresh).then(setSuggestions).catch(() => undefined);
  }, []);

  useFocusEffect(useCallback(() => {
    checkActive();
    loadSuggestions();
  }, [checkActive, loadSuggestions]));

  // Last vehicle the patient chose.
  useEffect(() => {
    AsyncStorage.getItem(LAST_VEHICLE_KEY).then((v) => {
      if (v && v in VEHICLE_LABELS && !route?.params?.vehicle) setVehicleType(v as VehicleType);
    }).catch(() => undefined);
  }, []);

  // Pickup from GPS on first open — only when location is already allowed (never prompts).
  useEffect(() => {
    if (gpsTried.current || route?.params?.from) return;
    gpsTried.current = true;
    (async () => {
      try {
        const perm = await Location.getForegroundPermissionsAsync();
        if (!perm.granted) return;
        const pos = await Location.getLastKnownPositionAsync();
        if (!pos) return;
        const point = { lat: pos.coords.latitude, lng: pos.coords.longitude };
        const label = await reverseGeocode(point);
        if (!label) return;
        setPickup((cur) => {
          if (cur) return cur; // the patient already typed something
          setPickupCoords(point);
          return label;
        });
      } catch {
        /* keep the field empty */
      }
    })();
  }, []);

  // Auto-open tracking once per active ride; going back shows the form plus a "Track" card.
  useEffect(() => {
    if (activeRide && !requested && !payRide && !ridePayment(activeRide)?.required && redirectedFor.current !== activeRide.id) {
      redirectedFor.current = activeRide.id;
      navigation.navigate('RideTrack', { rideId: activeRide.id });
    }
  }, [activeRide?.id]);

  // Pre-fill from "Add shuttle" on an appointment / "Ride again" / "Return trip".
  useEffect(() => {
    const p = route?.params ?? {};
    if (p.from) {
      setPickup(p.from);
      setPickupCoords(paramPoint(p.fromLat, p.fromLng));
    }
    if (p.to) {
      setDropoff(p.to);
      setDropoffCoords(paramPoint(p.toLat, p.toLng));
    }
    if (p.vehicle && p.vehicle in VEHICLE_LABELS) setVehicleType(p.vehicle);
    if (p.appointmentId !== undefined) setAppointmentId(numOrNull(p.appointmentId));
    if (p.from || p.to) setQuotes([]);
  }, [route?.params?.from, route?.params?.to, route?.params?.fromLat, route?.params?.toLat, route?.params?.appointmentId, route?.params?.vehicle]);

  // Keep the focused address field near the top so its suggestions sit above the keyboard.
  function scrollToField(which: 'pickup' | 'dropoff') {
    const y = sheetY.current + fieldY.current[which] - 12;
    setTimeout(() => scrollRef.current?.scrollTo({ y: Math.max(0, y), animated: true }), 150);
  }

  function changePickup(address: string, coords: GeoPoint | null) {
    setPickup(address);
    setPickupCoords(coords);
    setQuotes([]);
  }

  function changeDropoff(address: string, coords: GeoPoint | null) {
    setDropoff(address);
    setDropoffCoords(coords);
    setAppointmentId(null); // a typed destination is no longer the appointment's practice
    setQuotes([]);
  }

  function pickSuggestion(s: Suggestion) {
    setDropoff(s.address);
    setDropoffCoords({ lat: s.lat, lng: s.lng });
    setAppointmentId(s.appointment_id ?? null);
    setQuotes([]);
    if (s.type === 'appointment' && s.arrive_by) {
      // Suggest a pickup ~45 min before the appointment when it's not right now.
      const at = new Date(new Date(s.arrive_by).getTime() - 45 * 60000);
      if (at.getTime() - Date.now() > 30 * 60000) {
        setWhen('later');
        setLaterDate(ymd(at));
        const hm = `${String(at.getHours()).padStart(2, '0')}:${String(Math.floor(at.getMinutes() / 15) * 15).padStart(2, '0')}`;
        setLaterTime(TIMES.includes(hm) ? hm : null);
      }
    }
  }

  function swapEnds() {
    const [p, pc, d, dc] = [pickup, pickupCoords, dropoff, dropoffCoords];
    setPickup(d);
    setPickupCoords(dc);
    setDropoff(p);
    setDropoffCoords(pc);
    setAppointmentId(null);
    setQuotes([]);
  }

  // Prices appear by themselves once both ends have coordinates.
  const fetchQuotes = useCallback(async () => {
    if (!pickupCoords || !dropoffCoords) return;
    const seq = ++quoteSeq.current;
    setLoadingQuotes(true);
    setQuoteError(null);
    try {
      const { data } = await api.post('/rides/quote', {
        pickup_lat: pickupCoords.lat,
        pickup_lng: pickupCoords.lng,
        dropoff_lat: dropoffCoords.lat,
        dropoff_lng: dropoffCoords.lng,
      });
      if (seq !== quoteSeq.current) return; // an older request finished late
      const list: RideQuote[] = data.quotes ?? [];
      setQuotes(list);
      setVehicleType((cur) => (list.some((q) => q.vehicle_type === cur) ? cur : (list[0]?.vehicle_type ?? cur)));
    } catch (e) {
      if (seq === quoteSeq.current) setQuoteError(validationMessage(e));
    } finally {
      if (seq === quoteSeq.current) setLoadingQuotes(false);
    }
  }, [pickupCoords?.lat, pickupCoords?.lng, dropoffCoords?.lat, dropoffCoords?.lng]);

  useEffect(() => {
    if (!pickupCoords || !dropoffCoords) return;
    const t = setTimeout(fetchQuotes, 400);
    return () => clearTimeout(t);
  }, [fetchQuotes]);

  // Free-text address (no suggestion picked): resolve both ends on the server, then price.
  async function quoteFromText() {
    if (!pickup.trim() || !dropoff.trim()) {
      Alert.alert('Missing info', 'Enter both a pickup and a drop-off address.');
      return;
    }
    setLoadingQuotes(true);
    setQuoteError(null);
    try {
      const { data } = await api.post('/rides/quote-by-address', {
        pickup_address: pickup,
        dropoff_address: dropoff,
        ...(pickupCoords ? { pickup_lat: pickupCoords.lat, pickup_lng: pickupCoords.lng } : {}),
        ...(dropoffCoords ? { dropoff_lat: dropoffCoords.lat, dropoff_lng: dropoffCoords.lng } : {}),
      });
      setPickupCoords(data.pickup);
      setDropoffCoords(data.dropoff); // triggers a priced (token) quote via the effect
    } catch (e) {
      setQuoteError(validationMessage(e));
    } finally {
      setLoadingQuotes(false);
    }
  }

  const selectedQuote = quotes.find((q) => q.vehicle_type === vehicleType);
  const scheduledAt = useMemo(() => {
    if (when !== 'later' || !laterTime) return null;
    const d = new Date(`${laterDate}T${laterTime}:00`);
    return Number.isFinite(d.getTime()) ? d : null;
  }, [when, laterDate, laterTime]);
  const todayTimes = useMemo(() => {
    if (laterDate !== ymd(new Date())) return TIMES;
    const min = Date.now() + 20 * 60000;
    return TIMES.filter((t) => new Date(`${laterDate}T${t}:00`).getTime() >= min);
  }, [laterDate, when]);

  async function requestRide() {
    if (!pickupCoords || !dropoffCoords || !pickup || !dropoff || !selectedQuote) return;
    if (when === 'later' && !scheduledAt) {
      Alert.alert('Choose a time', 'Pick the date and time you want to be picked up.');
      return;
    }
    if (scheduledAt && scheduledAt.getTime() < Date.now() + 15 * 60000) {
      Alert.alert('Too soon', 'Scheduled pickups need to be at least 15 minutes from now — or choose "Now".');
      return;
    }
    setRequesting(true);
    try {
      const { data } = await api.post('/rides', {
        pickup_address: pickup,
        pickup_lat: pickupCoords.lat,
        pickup_lng: pickupCoords.lng,
        dropoff_address: dropoff,
        dropoff_lat: dropoffCoords.lat,
        dropoff_lng: dropoffCoords.lng,
        vehicle_type: vehicleType,
        wait_and_return: waitAndReturn,
        ...(selectedQuote.quote_token ? { quote_token: selectedQuote.quote_token } : {}),
        ...(scheduledAt ? { scheduled_for: scheduledAt.toISOString() } : {}),
        ...(notes.trim() ? { pickup_notes: notes.trim() } : {}),
        ...(appointmentId ? { appointment_id: appointmentId } : {}),
      });
      AsyncStorage.setItem(LAST_VEHICLE_KEY, vehicleType).catch(() => undefined);
      const ride = (data?.data ?? data) as Partial<RideLike> | undefined;
      const pay = ridePayment(ride);
      const at = scheduledAt ? scheduledAt.toLocaleString(undefined, { weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) : null;
      if (ride?.id && pay?.required) {
        setPayRide({ id: ride.id, amount: pay.amount, fare: selectedQuote.fare ?? null });
      } else if (ride?.id) {
        setRequested({ id: ride.id, fare: selectedQuote.fare ?? null, at });
      } else {
        await checkActive();
      }
      loadSuggestions(true);
    } catch (e) {
      Alert.alert('Could not request ride', validationMessage(e));
      // A price that expired comes back as a new quote; refresh so the patient sees the current fare.
      fetchQuotes();
    } finally {
      setRequesting(false);
    }
  }

  async function cancelUnpaid() {
    if (!activeRide) return;
    setCancellingUnpaid(true);
    try {
      await api.post(`/rides/${activeRide.id}/cancel`, { reason: 'Payment not completed' });
    } catch (e) {
      Alert.alert('Could not cancel', apiErrorMessage(e));
    } finally {
      setCancellingUnpaid(false);
      checkActive();
    }
  }

  const showWhereTo = !dropoffCoords && suggestions.length > 0;
  const pickupShortcuts = suggestions.filter((s) => s.type === 'saved' && s.kind === 'home');

  return (
    <ScrollView
      ref={scrollRef}
      style={styles.container}
      contentContainerStyle={{ paddingTop: insets.top + 8, paddingBottom: 280 }}
      keyboardShouldPersistTaps="handled"
    >
      <PaymentSheet
        visible={!!payRide}
        payable={payRide ? { type: 'ride', id: payRide.id } : undefined}
        amount={payRide?.amount}
        title="Shuttle trip"
        onPaid={() => {
          const p = payRide;
          setPayRide(null);
          if (p) setRequested({ id: p.id, fare: p.fare, at: scheduledAt ? scheduledAt.toLocaleString() : null });
          checkActive();
        }}
        onClose={() => {
          setPayRide(null);
          checkActive();
        }}
      />
      <SuccessModal
        visible={!!requested}
        title={requested?.at ? 'Shuttle scheduled' : 'Ride requested'}
        message={requested?.at ? `We'll match a driver before your pickup on ${requested.at} and let you know who is coming.` : "We're finding the nearest available driver. You'll get a notification when one is assigned."}
        details={[
          { label: 'Pickup', value: pickup },
          { label: 'Drop-off', value: dropoff },
          ...(requested?.at ? [{ label: 'Pickup time', value: requested.at }] : []),
          ...(requested?.fare != null ? [{ label: 'Fare', value: `R ${Number(requested.fare).toFixed(2)}` }] : []),
        ]}
        primaryLabel="Track my ride"
        onPrimary={() => {
          const id = requested?.id;
          setRequested(null);
          if (id) {
            redirectedFor.current = id;
            hadActive.current = true;
            navigation.navigate('RideTrack', { rideId: id });
          }
        }}
      />
      <SavePlaceSheet suggestion={saveFor} onClose={() => setSaveFor(null)} onSaved={() => { setSaveFor(null); loadSuggestions(true); }} />
      <DatePickerSheet visible={dateOpen} value={laterDate} min={ymd(new Date())} title="Pickup date" onClose={() => setDateOpen(false)} onPick={(d) => { setLaterDate(d); setLaterTime(null); setDateOpen(false); }} />

      <Text style={styles.title}>Book a shuttle</Text>
      <View style={styles.mapWrap}>
        <RideMap pickup={pickupCoords} dropoff={dropoffCoords} showUserLocation={!pickupCoords && !dropoffCoords} height={200} />
      </View>

      <WidgetHost screen="shuttle" style={{ marginHorizontal: 16, marginTop: 12 }} />

      <View style={styles.sheet} onLayout={(e) => { sheetY.current = e.nativeEvent.layout.y; }}>
        {activeRide && ridePayment(activeRide)?.required ? (
          <View style={styles.activeCard}>
            <Ionicons name="card-outline" size={26} color={pa.signal} />
            <View style={{ flex: 1 }}>
              <Text style={styles.activeTitle}>Waiting for payment</Text>
              <Text style={styles.activeSub} numberOfLines={2}>Pay R {Number(ridePayment(activeRide)?.amount ?? 0).toFixed(2)} to send your trip to drivers. You only pay the final fare.</Text>
              <View style={{ flexDirection: 'row', gap: 8, marginTop: 8 }}>
                <PaButton title="Pay now" onPress={() => setPayRide({ id: activeRide.id, amount: Number(ridePayment(activeRide)?.amount ?? 0), fare: null })} style={{ flex: 1 }} />
                <PaButton title="Cancel" variant="ghost" loading={cancellingUnpaid} onPress={cancelUnpaid} style={{ flex: 1 }} />
              </View>
            </View>
          </View>
        ) : activeRide ? (
          <Pressable style={styles.activeCard} onPress={() => navigation.navigate('RideTrack', { rideId: activeRide.id })}>
            <Ionicons name="navigate-circle-outline" size={26} color={pa.info} />
            <View style={{ flex: 1 }}>
              <Text style={styles.activeTitle}>You have a shuttle booked</Text>
              <Text style={styles.activeSub} numberOfLines={1}>{activeRide.dropoff_address ?? 'Tap to track your ride'}</Text>
            </View>
            <Text style={styles.activeLink}>Track</Text>
          </Pressable>
        ) : null}

        <View onLayout={(e) => { fieldY.current.pickup = e.nativeEvent.layout.y; }}>
          <Text style={styles.label}>Pick up</Text>
          <AddressAutocomplete value={pickup} onChange={changePickup} placeholder="Start typing your address" allowCurrentLocation onFocus={() => scrollToField('pickup')} />
          {!pickupCoords && pickupShortcuts.length ? (
            <View style={styles.chipRow}>
              {pickupShortcuts.map((s) => (
                <Pressable key={s.id} style={styles.chip} onPress={() => changePickup(s.address, { lat: s.lat, lng: s.lng })}>
                  <Feather name={suggestionIcon(s) as any} size={13} color={pa.ink} />
                  <Text style={styles.chipText}>{s.label}</Text>
                </Pressable>
              ))}
            </View>
          ) : null}
        </View>

        <View style={styles.swapRow}>
          <Pressable onPress={swapEnds} hitSlop={10} style={styles.swapBtn} accessibilityLabel="Swap pickup and drop-off">
            <Feather name="repeat" size={14} color={pa.ink} />
            <Text style={styles.swapText}>Swap</Text>
          </Pressable>
        </View>

        <View onLayout={(e) => { fieldY.current.dropoff = e.nativeEvent.layout.y; }}>
          <Text style={styles.label}>Drop off</Text>
          <AddressAutocomplete value={dropoff} onChange={changeDropoff} placeholder="Where to? Clinic, pharmacy, lab…" onFocus={() => scrollToField('dropoff')} />
          {appointmentId ? (
            <Text style={styles.linked}><Feather name="calendar" size={12} color={pa.go} /> Linked to your appointment — shows on it once booked.</Text>
          ) : null}
        </View>

        {showWhereTo ? (
          <View style={styles.whereTo}>
            <Text style={styles.whereTitle}>Where to?</Text>
            {suggestions.map((s) => (
              <Pressable key={s.id} onPress={() => pickSuggestion(s)} style={({ pressed }) => [styles.sRow, s.type === 'appointment' && styles.sRowHot, pressed && { opacity: 0.7 }]}>
                <View style={[styles.sIcon, s.type === 'appointment' && { backgroundColor: pa.go }]}>
                  <Feather name={suggestionIcon(s) as any} size={16} color={s.type === 'appointment' ? '#fff' : pa.ink} />
                </View>
                <View style={{ flex: 1 }}>
                  <Text style={styles.sLabel} numberOfLines={1}>{s.label}</Text>
                  {s.sub ? <Text style={styles.sSub} numberOfLines={1}>{s.sub}</Text> : null}
                </View>
                {s.type !== 'saved' && s.type !== 'appointment' ? (
                  <Pressable onPress={() => setSaveFor(s)} hitSlop={12} accessibilityLabel={`Save ${s.label}`}>
                    <Feather name="star" size={18} color={pa.muted} />
                  </Pressable>
                ) : null}
              </Pressable>
            ))}
            <Pressable onPress={() => navigation.navigate('Profile', { screen: 'SavedPlaces' })} style={{ paddingVertical: 8 }}>
              <Text style={styles.manage}>Manage saved places</Text>
            </Pressable>
          </View>
        ) : null}

        {/* When */}
        <Text style={[styles.label, { marginTop: 10 }]}>When</Text>
        <View style={styles.segment}>
          {(['now', 'later'] as const).map((w) => (
            <Pressable key={w} onPress={() => setWhen(w)} style={[styles.segBtn, when === w && styles.segOn]}>
              <Feather name={w === 'now' ? 'zap' : 'calendar'} size={14} color={when === w ? '#fff' : pa.ink} />
              <Text style={[styles.segText, when === w && { color: '#fff' }]}>{w === 'now' ? 'Now' : 'Schedule'}</Text>
            </Pressable>
          ))}
        </View>
        {when === 'later' ? (
          <View style={{ marginBottom: 8 }}>
            <Pressable onPress={() => setDateOpen(true)} style={styles.dateBtn}>
              <Feather name="calendar" size={15} color={pa.ink} />
              <Text style={styles.dateText}>{new Date(`${laterDate}T12:00:00`).toLocaleDateString(undefined, { weekday: 'long', day: 'numeric', month: 'long' })}</Text>
              <Feather name="chevron-down" size={15} color={pa.muted} />
            </Pressable>
            <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 6, paddingVertical: 6 }}>
              {todayTimes.length ? todayTimes.map((t) => (
                <Pressable key={t} onPress={() => setLaterTime(t)} style={[styles.timeChip, laterTime === t && styles.timeOn]}>
                  <Text style={[styles.timeText, laterTime === t && { color: '#fff' }]}>{t}</Text>
                </Pressable>
              )) : <Text style={styles.sSub}>No times left today — choose another date.</Text>}
            </ScrollView>
          </View>
        ) : null}

        <View style={styles.switchRow}>
          <View style={{ flex: 1 }}>
            <Text style={styles.switchTitle}>Return leg</Text>
            <Text style={styles.sSub}>The driver brings you home after your visit.</Text>
          </View>
          <Switch value={waitAndReturn} onValueChange={setWaitAndReturn} />
        </View>

        <Text style={[styles.label, { marginTop: 10 }]}>Note for the driver (optional)</Text>
        <TextInput
          value={notes}
          onChangeText={setNotes}
          placeholder="e.g. Gate 3 · I use a walker · call when outside"
          placeholderTextColor={pa.muted2}
          style={styles.notes}
          maxLength={500}
        />

        {/* Prices */}
        {pickup && dropoff && (!pickupCoords || !dropoffCoords) ? (
          <PaButton title={loadingQuotes ? 'Finding the addresses…' : 'Show prices'} onPress={quoteFromText} disabled={loadingQuotes} style={{ marginVertical: 12 }} />
        ) : null}
        {loadingQuotes && pickupCoords && dropoffCoords ? (
          <View style={styles.priceLoading}><ActivityIndicator color={pa.ink} /><Text style={styles.sSub}>Getting prices…</Text></View>
        ) : null}
        {quoteError ? (
          <Pressable onPress={pickupCoords && dropoffCoords ? fetchQuotes : quoteFromText} style={styles.quoteErr}>
            <Text style={styles.quoteErrText}>{quoteError}</Text>
            <Text style={styles.manage}>Try again</Text>
          </Pressable>
        ) : null}

        {quotes.length > 0 && (
          <>
            {(Object.keys(VEHICLE_LABELS) as VehicleType[]).map((vt) => {
              const q = quotes.find((x) => x.vehicle_type === vt);
              if (!q) return null;
              const meta = VEHICLE_LABELS[vt];
              const active = vehicleType === vt;
              return (
                <Pressable key={vt} onPress={() => setVehicleType(vt)} style={[styles.vehicleRow, active && styles.vehicleRowActive]}>
                  <View style={[styles.vIcon, active && { backgroundColor: pa.ink }]}>
                    <Ionicons name={meta.icon} size={20} color={active ? '#fff' : pa.ink} />
                  </View>
                  <View style={{ flex: 1 }}>
                    <Text style={styles.vehicleLabel}>{meta.label}</Text>
                    <Text style={styles.vehicleSub}>{meta.sub}</Text>
                  </View>
                  <View style={{ alignItems: 'flex-end' }}>
                    <Text style={styles.vehicleFare}>R {Math.round(q.fare)}</Text>
                    <Text style={styles.vehicleEta}>{`${q.eta_minutes} min trip · ${Number(q.distance_km).toFixed(1)} km`}</Text>
                  </View>
                </Pressable>
              );
            })}
            {selectedQuote?.quote_token ? <Text style={styles.lockNote}><Feather name="lock" size={11} color={pa.muted} /> Price held for this booking.</Text> : null}

            <PaButton
              title={selectedQuote ? `${when === 'later' ? 'Schedule' : 'Confirm'} · R ${Math.round(selectedQuote.fare)}` : 'Confirm'}
              onPress={requestRide}
              loading={requesting}
              disabled={!selectedQuote || (when === 'later' && !laterTime)}
              style={{ marginTop: 8 }}
            />
          </>
        )}

        <PaButton title="Recurring trips" variant="ghost" onPress={() => navigation.navigate('RideSeries')} style={{ marginTop: 12 }} />
      </View>
    </ScrollView>
  );
}

/** "Save this place" — Home, Work or a named place. */
function SavePlaceSheet({ suggestion, onClose, onSaved }: { suggestion: Suggestion | null; onClose: () => void; onSaved: () => void }) {
  const [kind, setKind] = useState<PlaceKind>('custom');
  const [label, setLabel] = useState('');
  const [busy, setBusy] = useState(false);
  useEffect(() => {
    if (suggestion) {
      setKind('custom');
      setLabel(suggestion.type === 'recent' ? '' : suggestion.label);
    }
  }, [suggestion?.id]);
  if (!suggestion) return null;

  async function save() {
    if (!suggestion) return;
    setBusy(true);
    try {
      await savePlace({ kind, label: kind === 'custom' ? label.trim() || undefined : undefined, address: suggestion.address, lat: suggestion.lat, lng: suggestion.lng });
      onSaved();
    } catch (e) {
      Alert.alert('Could not save', apiErrorMessage(e));
    } finally {
      setBusy(false);
    }
  }

  return (
    <Modal visible transparent animationType="slide" onRequestClose={onClose}>
      <Pressable style={styles.scrim} onPress={onClose} />
      <View style={styles.modalSheet}>
        <Text style={styles.whereTitle}>Save this place</Text>
        <Text style={[styles.sSub, { marginBottom: 12 }]} numberOfLines={2}>{suggestion.address}</Text>
        <View style={styles.segment}>
          {(['home', 'work', 'custom'] as PlaceKind[]).map((k) => (
            <Pressable key={k} onPress={() => setKind(k)} style={[styles.segBtn, kind === k && styles.segOn]}>
              <Feather name={k === 'home' ? 'home' : k === 'work' ? 'briefcase' : 'star'} size={14} color={kind === k ? '#fff' : pa.ink} />
              <Text style={[styles.segText, kind === k && { color: '#fff' }]}>{k === 'home' ? 'Home' : k === 'work' ? 'Work' : 'Other'}</Text>
            </Pressable>
          ))}
        </View>
        {kind === 'custom' ? (
          <TextInput value={label} onChangeText={setLabel} placeholder="Name, e.g. Dialysis centre" placeholderTextColor={pa.muted2} style={styles.notes} maxLength={60} />
        ) : (
          <Text style={[styles.sSub, { marginBottom: 8 }]}>This replaces your current {kind === 'home' ? 'Home' : 'Work'} if you have one.</Text>
        )}
        <PaButton title="Save place" onPress={save} loading={busy} style={{ marginTop: 8 }} />
        <PaButton title="Cancel" variant="ghost" onPress={onClose} style={{ marginTop: 8 }} />
      </View>
    </Modal>
  );
}

function paramPoint(lat: unknown, lng: unknown): GeoPoint | null {
  const la = Number(lat);
  const ln = Number(lng);
  if (lat == null || lng == null || lat === '' || lng === '' || !Number.isFinite(la) || !Number.isFinite(ln)) return null;
  return { lat: la, lng: ln };
}

function numOrNull(v: unknown): number | null {
  const n = Number(v);
  return v != null && v !== '' && Number.isFinite(n) && n > 0 ? n : null;
}

/** Laravel 422s carry per-field messages; show them all (e.g. both addresses not found). */
function validationMessage(e: unknown) {
  const errors = (e as any)?.response?.data?.errors;
  if (errors && typeof errors === 'object') {
    const msgs = Object.values(errors).flat().filter((m): m is string => typeof m === 'string');
    if (msgs.length) return msgs.join('\n');
  }
  return apiErrorMessage(e);
}

const styles = StyleSheet.create({
  container: { flex: 1, backgroundColor: pa.paper },
  title: { fontFamily: paFonts.black, fontSize: 22, lineHeight: 28, color: pa.ink, marginHorizontal: 16, marginBottom: 10 },
  mapWrap: { marginHorizontal: 16 },
  sheet: { padding: 16, backgroundColor: pa.paper },
  activeCard: { flexDirection: 'row', alignItems: 'center', gap: 10, borderWidth: 1, borderColor: pa.info, backgroundColor: '#EAF1F8', padding: 12, marginBottom: 14 },
  activeTitle: { fontFamily: paFonts.bold, fontSize: 14, lineHeight: 18, color: pa.ink },
  activeSub: { fontFamily: paFonts.regular, fontSize: 12, lineHeight: 16, color: pa.muted, marginTop: 2 },
  activeLink: { fontFamily: paFonts.black, fontSize: 13, color: pa.info },
  label: { fontFamily: paFonts.black, fontSize: 11, letterSpacing: 1.2, textTransform: 'uppercase', color: pa.muted, marginBottom: 6 },
  chipRow: { flexDirection: 'row', flexWrap: 'wrap', gap: 6, marginTop: -4, marginBottom: 6 },
  chip: { flexDirection: 'row', alignItems: 'center', gap: 5, borderWidth: 1, borderColor: pa.line, backgroundColor: pa.surface, borderRadius: 999, paddingHorizontal: 10, paddingVertical: 6 },
  chipText: { fontFamily: paFonts.bold, fontSize: 12, color: pa.ink },
  swapRow: { alignItems: 'flex-end', marginTop: -4, marginBottom: 2 },
  swapBtn: { flexDirection: 'row', alignItems: 'center', gap: 4, paddingVertical: 2 },
  swapText: { fontFamily: paFonts.bold, fontSize: 12, color: pa.ink },
  linked: { fontFamily: paFonts.bold, fontSize: 12, color: pa.go, marginTop: -4, marginBottom: 6 },
  whereTo: { borderWidth: 1, borderColor: pa.line, backgroundColor: pa.surface, padding: 10, marginBottom: 6 },
  whereTitle: { fontFamily: paFonts.black, fontSize: 15, color: pa.ink, marginBottom: 6 },
  sRow: { flexDirection: 'row', alignItems: 'center', gap: 10, paddingVertical: 9, borderBottomWidth: 1, borderBottomColor: pa.lineSoft },
  sRowHot: { backgroundColor: pa.goWash, marginHorizontal: -10, paddingHorizontal: 10 },
  sIcon: { width: 32, height: 32, borderRadius: 16, alignItems: 'center', justifyContent: 'center', backgroundColor: pa.paper },
  sLabel: { fontFamily: paFonts.bold, fontSize: 14, color: pa.ink },
  sSub: { fontFamily: paFonts.regular, fontSize: 12, color: pa.muted, marginTop: 1 },
  manage: { fontFamily: paFonts.bold, fontSize: 13, color: pa.info },
  segment: { flexDirection: 'row', gap: 6, marginBottom: 8 },
  segBtn: { flex: 1, flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6, borderWidth: 1, borderColor: pa.line, backgroundColor: pa.surface, paddingVertical: 10 },
  segOn: { backgroundColor: pa.ink, borderColor: pa.ink },
  segText: { fontFamily: paFonts.bold, fontSize: 13, color: pa.ink },
  dateBtn: { flexDirection: 'row', alignItems: 'center', gap: 8, borderWidth: 1, borderColor: pa.line, backgroundColor: pa.surface, padding: 11 },
  dateText: { flex: 1, fontFamily: paFonts.bold, fontSize: 14, color: pa.ink },
  timeChip: { borderWidth: 1, borderColor: pa.line, backgroundColor: pa.surface, paddingHorizontal: 12, paddingVertical: 8 },
  timeOn: { backgroundColor: pa.ink, borderColor: pa.ink },
  timeText: { fontFamily: paFonts.bold, fontSize: 13, color: pa.ink },
  switchRow: { flexDirection: 'row', alignItems: 'center', gap: 10, borderWidth: 1, borderColor: pa.line, backgroundColor: pa.surface, padding: 12, marginTop: 6 },
  switchTitle: { fontFamily: paFonts.bold, fontSize: 14, color: pa.ink },
  notes: { borderWidth: 1, borderColor: pa.line, backgroundColor: pa.surface, padding: 11, fontFamily: paFonts.regular, fontSize: 14, color: pa.ink, marginBottom: 6 },
  priceLoading: { flexDirection: 'row', alignItems: 'center', gap: 8, paddingVertical: 14 },
  quoteErr: { borderWidth: 1, borderColor: '#F2C4C4', backgroundColor: '#FBEAEA', padding: 10, marginVertical: 8 },
  quoteErrText: { fontFamily: paFonts.regular, fontSize: 13, color: pa.sats.red, marginBottom: 4 },
  vehicleRow: { flexDirection: 'row', alignItems: 'center', gap: 12, borderWidth: 1, borderColor: pa.line, backgroundColor: pa.surface, padding: 12, marginBottom: 6 },
  vehicleRowActive: { borderColor: pa.ink, borderWidth: 2, backgroundColor: pa.beaconWash },
  vIcon: { width: 38, height: 38, borderRadius: 19, alignItems: 'center', justifyContent: 'center', backgroundColor: pa.paper },
  vehicleLabel: { fontFamily: paFonts.bold, fontSize: 15, color: pa.ink },
  vehicleSub: { fontFamily: paFonts.regular, fontSize: 12, color: pa.muted, marginTop: 2 },
  vehicleFare: { fontFamily: paFonts.black, fontSize: 18, color: pa.ink },
  vehicleEta: { fontFamily: paFonts.regular, fontSize: 11, color: pa.muted, marginTop: 2 },
  lockNote: { fontFamily: paFonts.regular, fontSize: 11, color: pa.muted, marginTop: 2, marginBottom: 2 },
  scrim: { flex: 1, backgroundColor: 'rgba(0,0,0,0.35)' },
  modalSheet: { backgroundColor: pa.paper, padding: 18, paddingBottom: 30 },
});
