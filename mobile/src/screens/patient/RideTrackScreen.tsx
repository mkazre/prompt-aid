import React, { useCallback, useEffect, useRef, useState } from 'react';
import { Alert, Image, Linking, Pressable, ScrollView, Share, StyleSheet, Text, TextInput, View } from 'react-native';
import { Feather } from '@expo/vector-icons';
import { useFocusEffect } from '@react-navigation/native';
import * as Location from 'expo-location';
import { api, apiErrorMessage } from '../../api/client';
import { PaAvatar, PaButton } from '../../components/pa';
import RideMap from '../../components/RideMap';
import TripRecorder from '../../components/safety/TripRecorder';
import { pa, paFonts, paShadow } from '../../theme';

type Point = [number, number];

/** Shape of RideStatusPresenter::forPatient() — GET /rides/{id}/live. */
interface LiveRide {
  id: number;
  ride_ref: string;
  status: string;
  status_label: string;
  is_active: boolean;
  is_expired?: boolean;
  dispatch?: { state: string | null; radius_km: number | null; drivers_notified?: number; scheduled_for?: string | null } | null;
  vehicle_type: string;
  pickup: { lat: number; lng: number; address: string | null };
  dropoff: { lat: number; lng: number; address: string | null };
  driver: {
    name: string;
    initials?: string;
    photo_url?: string | null;
    phone?: string | null;
    vehicle?: string | null;
    plate?: string | null;
    rating?: number | null;
    lat?: number | null;
    lng?: number | null;
    heading?: number | null;
    location_age_s?: number | null;
  } | null;
  eta: { minutes: number; distance_km: number; target: 'pickup' | 'dropoff' } | null;
  route: { key: string | null; points: Point[] | null };
  trip_route: { key: string; points: Point[] | null };
  fare?: { quoted: number | null; final: number | null };
  trip_pin?: string | null;
  share_url?: string | null;
  rating?: { rating: number; comment: string | null; tags?: string[] } | false | null;
  rating_tags?: { praise: string[]; issue: string[] } | null;
  cancellation?: { reason: string | null; fee: number } | null;
  /** Driver has arrived: free waiting minutes, then a per-minute fee. */
  waiting?: { arrived_at: string; free_wait_min: number; rate_per_min: number } | null;
  created_at?: string | null;
  completed_at?: string | null;
  server_time?: string;
  poll_ms: number;
}

const STATUS_COLOURS: Record<string, string> = {
  requested: '#E4701E',
  accepted: '#1F5FBF',
  driver_enroute: '#1F5FBF',
  arrived: '#6A4C93',
  in_progress: '#12805C',
  completed: '#12805C',
  cancelled: '#C8102E',
};

/**
 * Live shuttle tracking: moving car (facing its direction of travel), road
 * route, ETA, trip PIN, call/share/SOS, cancel with the exact fee shown
 * first, and rating once the trip is complete.
 */
export default function RideTrackScreen({ route: navRoute, navigation }: any) {
  const { rideId } = navRoute.params;
  const [ride, setRide] = useState<LiveRide | null>(null);
  const [activeRoute, setActiveRoute] = useState<Point[] | null>(null);
  const [tripRoute, setTripRoute] = useState<Point[] | null>(null);
  const [stars, setStars] = useState(0);
  const [comment, setComment] = useState('');
  const [tags, setTags] = useState<string[]>([]);
  const [now, setNow] = useState(Date.now());
  const clockSkew = useRef(0); // server time minus phone time, for the waiting countdown
  const [busy, setBusy] = useState(false);
  const keys = useRef<{ rk: string | null; tk: string | null }>({ rk: null, tk: null });
  const timer = useRef<ReturnType<typeof setTimeout> | null>(null);

  const poll = useCallback(async () => {
    try {
      const { data } = await api.get(`/rides/${rideId}/live`, { params: { rk: keys.current.rk ?? undefined, tk: keys.current.tk ?? undefined } });
      const live = data as LiveRide;
      // Route geometry is only sent when it changed (keyed), so keep the last one.
      if (live.route?.points) setActiveRoute(live.route.points);
      if (!live.route?.key) setActiveRoute(null);
      if (live.trip_route?.points) setTripRoute(live.trip_route.points);
      keys.current = { rk: live.route?.key ?? null, tk: live.trip_route?.key ?? null };
      if (live.server_time) clockSkew.current = Date.parse(live.server_time) - Date.now();
      setRide(live);
      if (live.poll_ms > 0) {
        timer.current = setTimeout(poll, Math.max(3000, live.poll_ms));
      }
    } catch {
      timer.current = setTimeout(poll, 8000);
    }
  }, [rideId]);

  useFocusEffect(useCallback(() => {
    poll();
    return () => {
      if (timer.current) clearTimeout(timer.current);
    };
  }, [poll]));

  async function cancel() {
    try {
      const { data: preview } = await api.get(`/rides/${rideId}/cancel-preview`);
      if (!preview.allowed) {
        Alert.alert('Cannot cancel', preview.reason ?? 'This trip can no longer be cancelled.');
        return;
      }
      const fee = Number(preview.fee ?? 0);
      const reasons: string[] = Array.isArray(preview.reasons) && preview.reasons.length ? preview.reasons : ['Plans changed'];
      const doCancel = async (reason: string) => {
        setBusy(true);
        try {
          await api.post(`/rides/${rideId}/cancel`, { reason, expected_fee: fee });
          if (timer.current) clearTimeout(timer.current);
          poll();
        } catch (e) {
          Alert.alert('Could not cancel', apiErrorMessage(e));
        } finally {
          setBusy(false);
        }
      };
      Alert.alert(
        fee > 0 ? `Cancel for R ${fee.toFixed(2)}?` : 'Cancel this trip for free?',
        `${preview.reason ?? ''}\n\nWhy are you cancelling?`,
        [...reasons.slice(0, 3).map((r) => ({ text: r, onPress: () => doCancel(r) })), { text: 'Keep my trip', style: 'cancel' as const }],
      );
    } catch (e) {
      Alert.alert('Could not cancel', apiErrorMessage(e));
    }
  }

  async function sos() {
    Alert.alert('Send an SOS?', 'Our support team will be alerted immediately and can see your trip.', [
      { text: 'Not now', style: 'cancel' },
      {
        text: 'Send SOS',
        style: 'destructive',
        onPress: async () => {
          let coords: { lat?: number; lng?: number } = {};
          try {
            const perm = await Location.getForegroundPermissionsAsync();
            if (perm.granted) {
              const pos = await Location.getCurrentPositionAsync({});
              coords = { lat: pos.coords.latitude, lng: pos.coords.longitude };
            }
          } catch {
            /* send without location */
          }
          try {
            const { data } = await api.post(`/rides/${rideId}/sos`, coords);
            const primary = (data.contacts ?? []).find((c: any) => c.is_primary) ?? data.contacts?.[0];
            Alert.alert('Help is on the way', data.message, primary ? [{ text: `Call ${primary.phone}`, onPress: () => Linking.openURL(primary.tel_url) }, { text: 'OK' }] : undefined);
          } catch (e) {
            Alert.alert('Could not send SOS', apiErrorMessage(e));
          }
        },
      },
    ]);
  }

  // Waiting countdown ticks every second while the driver waits at the pickup.
  const waiting = ride?.waiting ?? null;
  useEffect(() => {
    if (!waiting) return;
    const t = setInterval(() => setNow(Date.now()), 1000);
    return () => clearInterval(t);
  }, [!!waiting]);

  function toggleTag(t: string) {
    setTags((cur) => (cur.includes(t) ? cur.filter((x) => x !== t) : [...cur, t]));
  }

  function rideAgain(reverse: boolean) {
    if (!ride) return;
    const [a, b] = reverse ? [ride.dropoff, ride.pickup] : [ride.pickup, ride.dropoff];
    navigation.navigate('ShuttleRequest', {
      from: a.address ?? '', fromLat: a.lat, fromLng: a.lng,
      to: b.address ?? '', toLat: b.lat, toLng: b.lng,
      vehicle: ride.vehicle_type,
    });
  }

  function getHelp(issue: 'help' | 'lost_item') {
    if (!ride) return;
    const when = ride.created_at ? new Date(ride.created_at).toLocaleString(undefined, { weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) : '';
    // SupportNew lives on the signed-in root stack; navigate() bubbles up to it.
    navigation.navigate('SupportNew', {
      rideId: ride.id,
      rideIssue: issue,
      category: 'shuttle',
      subject: issue === 'lost_item' ? `Lost item - trip ${ride.ride_ref}` : `Help with trip ${ride.ride_ref}`,
      message: issue === 'lost_item' ? `I think I left something in the vehicle on my trip${when ? ` on ${when}` : ''}. The item is: ` : 'What went wrong: ',
    });
  }

  async function rate() {
    if (!stars) return;
    setBusy(true);
    try {
      const allowed = (stars >= 4 ? ride?.rating_tags?.praise : ride?.rating_tags?.issue) ?? [];
      const chosen = tags.filter((t) => allowed.includes(t));
      await api.post(`/rides/${rideId}/review`, { rating: stars, comment: comment || undefined, ...(chosen.length ? { tags: chosen } : {}) });
      poll();
    } catch (e) {
      Alert.alert('Could not save rating', apiErrorMessage(e));
    } finally {
      setBusy(false);
    }
  }

  if (!ride) return <TrackSkeleton />;

  const d = ride.driver;
  const colour = STATUS_COLOURS[ride.status] ?? pa.ink;
  const canCancel = ['requested', 'accepted', 'driver_enroute', 'arrived'].includes(ride.status);
  const fare = ride.fare?.final ?? ride.fare?.quoted ?? null;

  return (
    <ScrollView style={styles.container} contentContainerStyle={{ paddingBottom: 40 }}>
      <RideMap
        pickup={{ lat: ride.pickup.lat, lng: ride.pickup.lng }}
        dropoff={{ lat: ride.dropoff.lat, lng: ride.dropoff.lng }}
        driver={d?.lat != null && d?.lng != null ? { lat: d.lat, lng: d.lng, heading: d.heading ?? null } : null}
        route={activeRoute}
        tripRoute={tripRoute}
        height={340}
      />
      {/* Status pill floating on the map ("Driver on the way"). */}
      <View style={styles.mapPill} pointerEvents="none">
        <View style={[styles.mapDot, { backgroundColor: ride.is_active ? pa.go : pa.muted2 }]} />
        <Text style={styles.mapPillText} numberOfLines={1}>{ride.status_label}</Text>
      </View>

      <View style={styles.sheet}>
        <View style={styles.grabber} />
        <View style={styles.etaRow}>
          <View style={{ flex: 1 }}>
            <Text style={styles.eta}>{ride.eta ? `${ride.eta.minutes} min` : ride.status_label}</Text>
            {ride.eta ? (
              <Text style={styles.etaSub}>
                {ride.eta.target === 'pickup' ? 'To your pickup' : `Arriving at ${shortPlace(ride.dropoff.address)}`} · {ride.eta.distance_km.toFixed(1)} km
              </Text>
            ) : ride.status === 'requested' && ride.is_active ? (
              <Text style={styles.etaSub}>
                {ride.dispatch?.drivers_notified
                  ? `Request sent to ${ride.dispatch.drivers_notified} driver${ride.dispatch.drivers_notified === 1 ? '' : 's'}${ride.dispatch.radius_km ? ` within ${ride.dispatch.radius_km} km` : ''}…`
                  : ride.dispatch?.state === 'no_drivers'
                    ? 'No driver accepted yet — try again or cancel at no charge.'
                    : ride.dispatch?.state === 'queue' && ride.dispatch?.scheduled_for
                      ? 'Scheduled — we will match a driver before your pickup time.'
                      : 'Finding the nearest available driver…'}
              </Text>
            ) : ride.is_expired ? (
              <Text style={styles.etaSub}>This request has closed. You were not charged.</Text>
            ) : null}
            {d && d.lat == null && ride.is_active ? <Text style={styles.etaSub}>Waiting for the driver's location…</Text> : null}
          </View>
          <View style={[styles.livePill, { backgroundColor: ride.is_active ? pa.signalWash : pa.lineSoft }]}>
            <Text style={[styles.livePillText, { color: ride.is_active ? pa.signal : colour }]}>{ride.is_active ? 'Live' : ride.status_label}</Text>
          </View>
        </View>
        {waiting ? <WaitingClock waiting={waiting} now={now + clockSkew.current} /> : null}

        {ride.trip_pin ? (
          <View style={styles.pinBox}>
            <Text style={styles.pinLabel}>Your trip PIN — tell the driver</Text>
            <Text style={styles.pin}>{ride.trip_pin}</Text>
          </View>
        ) : null}

        <View style={styles.driverCard}>
          {d?.photo_url ? <Image source={{ uri: d.photo_url }} style={styles.photo} /> : <PaAvatar name={d?.name ?? '?'} size={50} color={pa.navy2} />}
          <View style={{ flex: 1 }}>
            <Text style={styles.driverName} numberOfLines={1}>{d?.name ?? 'Matching you with a driver…'}</Text>
            {d?.vehicle || d?.plate ? <Text style={styles.driverMeta} numberOfLines={1}>{[d?.vehicle, d?.plate].filter(Boolean).join(' · ')}</Text> : null}
          </View>
          {d?.rating ? (
            <View style={{ flexDirection: 'row', alignItems: 'center', gap: 4 }}>
              <Feather name="star" size={14} color="#E0A100" />
              <Text style={styles.rating}>{Number(d.rating).toFixed(1)}</Text>
            </View>
          ) : null}
        </View>
        {/* The plate is what you look for on the street, so make it big. */}
        {d?.plate ? (
          <View style={styles.plate} accessibilityLabel={`Number plate ${d.plate}`}>
            <Text style={styles.plateText}>{d.plate}</Text>
          </View>
        ) : null}

        <View style={styles.actions}>
          <View style={styles.typePill}>
            <Text style={styles.typePillText}>{headline(ride.vehicle_type)}</Text>
          </View>
          {d?.phone ? (
            <Pressable style={styles.action} onPress={() => Linking.openURL(`tel:${d.phone}`)}>
              <Feather name="phone" size={14} color={pa.ink} />
              <Text style={styles.actionText}>Call</Text>
            </Pressable>
          ) : null}
          {ride.is_active ? (
            <Pressable style={[styles.action, styles.sos]} onPress={sos}>
              <Feather name="alert-octagon" size={14} color="#fff" />
              <Text style={[styles.actionText, { color: '#fff' }]}>SOS</Text>
            </Pressable>
          ) : null}
        </View>

        <View style={styles.fareRow}>
          <View style={{ flex: 1 }}>
            <Text style={styles.fareLabel}>{ride.fare?.final != null ? 'Fare' : 'Fixed fare'}</Text>
            <Text style={styles.fare}>{fare != null ? `R ${fare.toFixed(2)}` : '—'}</Text>
          </View>
          {ride.share_url ? (
            <Pressable style={styles.shareBtn} onPress={() => Share.share({ message: `Follow my Prompt Aid trip: ${ride.share_url}` })}>
              <Text style={styles.shareText}>Share trip</Text>
            </Pressable>
          ) : null}
        </View>

        {/* Trip audio recording (safety) — record button, other-party notice, link to both sides' recordings. */}
        <TripRecorder rideId={rideId} role="patient" onOpenRecordings={() => navigation.navigate('RideRecordings', { rideId })} />

        <View style={styles.tripBox}>
          <View style={styles.tripLineRow}>
            <View style={[styles.tripDot, { backgroundColor: pa.beacon }]} />
            <Text style={styles.tripLine} numberOfLines={2}>{ride.pickup.address ?? '—'}</Text>
          </View>
          <View style={styles.tripLineRow}>
            <View style={[styles.tripDot, { backgroundColor: pa.signal, borderRadius: 2 }]} />
            <Text style={styles.tripLine} numberOfLines={2}>{ride.dropoff.address ?? '—'}</Text>
          </View>
          <Text style={styles.tripRef}>{ride.ride_ref}</Text>
        </View>

        {ride.cancellation ? (
          <View style={styles.notice}>
            <Text style={styles.noticeText}>Cancelled{ride.cancellation.reason ? ` — ${ride.cancellation.reason}` : ''}{ride.cancellation.fee > 0 ? ` · fee R ${ride.cancellation.fee.toFixed(2)}` : ''}</Text>
          </View>
        ) : null}

        {canCancel ? <PaButton title="Cancel trip" variant="ghost" onPress={cancel} loading={busy} style={{ marginTop: 12 }} /> : null}

        {ride.status === 'completed' && ride.rating === false ? (
          <View style={styles.rateBox}>
            <Text style={styles.rateTitle}>How was your trip?</Text>
            <View style={{ flexDirection: 'row', gap: 6, marginBottom: 10 }}>
              {[1, 2, 3, 4, 5].map((n) => (
                <Pressable key={n} onPress={() => setStars(n)} hitSlop={6}><Text style={{ fontSize: 34, color: n <= stars ? pa.beacon : pa.line }}>★</Text></Pressable>
              ))}
            </View>
            {stars && ride.rating_tags ? (
              <>
                <Text style={styles.chipsTitle}>{stars >= 4 ? 'What went well?' : 'What went wrong?'}</Text>
                <View style={styles.chips}>
                  {(stars >= 4 ? ride.rating_tags.praise : ride.rating_tags.issue).map((t) => (
                    <Pressable key={t} onPress={() => toggleTag(t)} style={[styles.chip, tags.includes(t) && styles.chipOn]}>
                      <Text style={[styles.chipText, tags.includes(t) && { color: '#fff' }]}>{t}</Text>
                    </Pressable>
                  ))}
                </View>
              </>
            ) : null}
            <TextInput value={comment} onChangeText={setComment} placeholder="Anything to add? (optional)" style={styles.input} multiline />
            <PaButton title="Submit rating" onPress={rate} loading={busy} disabled={!stars} />
          </View>
        ) : null}

        {ride.status === 'completed' && ride.rating && ride.rating.tags?.length ? (
          <Text style={styles.ratedTags}>You said: {ride.rating.tags.join(' · ')}</Text>
        ) : null}

        {!ride.is_active && (ride.status === 'completed' || ride.status === 'cancelled' || ride.is_expired) ? (
          <>
            <View style={{ flexDirection: 'row', gap: 8, marginTop: 14 }}>
              <PaButton title="Ride again" onPress={() => rideAgain(false)} style={{ flex: 1 }} />
              <PaButton title="Return trip" variant="ghost" onPress={() => rideAgain(true)} style={{ flex: 1 }} />
            </View>
            <View style={styles.helpBox}>
              <Pressable style={styles.helpRow} onPress={() => getHelp('help')}>
                <Feather name="help-circle" size={18} color={pa.ink} />
                <Text style={styles.helpText}>Get help with this trip</Text>
                <Feather name="chevron-right" size={16} color={pa.muted} />
              </Pressable>
              {ride.status === 'completed' ? (
                <Pressable style={[styles.helpRow, { borderTopWidth: 1, borderTopColor: pa.lineSoft }]} onPress={() => getHelp('lost_item')}>
                  <Feather name="briefcase" size={18} color={pa.ink} />
                  <Text style={styles.helpText}>I left something in the vehicle</Text>
                  <Feather name="chevron-right" size={16} color={pa.muted} />
                </Pressable>
              ) : null}
            </View>
          </>
        ) : null}
      </View>
    </ScrollView>
  );
}

/** Driver waiting at the pickup: free minutes left, then the waiting fee. */
function WaitingClock({ waiting, now }: { waiting: NonNullable<LiveRide['waiting']>; now: number }) {
  const freeUntil = Date.parse(waiting.arrived_at) + Math.max(0, waiting.free_wait_min) * 60000;
  const left = Math.round((freeUntil - now) / 1000);
  if (left > 0) {
    const m = Math.floor(left / 60);
    const s = String(left % 60).padStart(2, '0');
    return <Text style={styles.waitText}>⏱ Driver is waiting · {m}:{s} free waiting left</Text>;
  }
  return (
    <Text style={styles.waitText}>
      ⏱ Free waiting is over{waiting.rate_per_min > 0 ? ` · R ${Number(waiting.rate_per_min).toFixed(2)}/min waiting fee applies` : ''}
    </Text>
  );
}

/** Grey outline of the screen while the trip loads (instead of a blank page). */
function TrackSkeleton() {
  return (
    <View style={styles.container}>
      <View style={{ height: 300, backgroundColor: pa.lineSoft }} />
      <View style={{ padding: 16, gap: 12 }}>
        <View style={[styles.skel, { height: 56, marginTop: -20 }]} />
        <View style={{ flexDirection: 'row', gap: 12, alignItems: 'center' }}>
          <View style={[styles.skel, { width: 56, height: 56, borderRadius: 28 }]} />
          <View style={{ flex: 1, gap: 8 }}>
            <View style={[styles.skel, { height: 14, width: '60%' }]} />
            <View style={[styles.skel, { height: 12, width: '40%' }]} />
          </View>
        </View>
        <View style={[styles.skel, { height: 90 }]} />
      </View>
    </View>
  );
}

function shortPlace(address?: string | null) {
  return (address ?? 'your stop').split(',')[0].trim();
}

function headline(v?: string | null) {
  return String(v ?? 'standard').replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());
}

const styles = StyleSheet.create({
  container: { flex: 1, backgroundColor: pa.surface },
  skel: { backgroundColor: pa.lineSoft, borderRadius: 10 },
  photo: { width: 56, height: 56, borderRadius: 28, backgroundColor: pa.lineSoft },
  plate: { alignSelf: 'flex-start', borderWidth: 2, borderColor: pa.ink, borderRadius: 8, paddingHorizontal: 10, paddingVertical: 5, backgroundColor: '#FFF8D6', marginBottom: 12 },
  plateText: { fontFamily: paFonts.black, fontSize: 17, letterSpacing: 1.5, color: pa.ink },
  waitText: { fontFamily: paFonts.bold, fontSize: 13, color: '#8A6100', backgroundColor: pa.beaconWash, borderRadius: 12, padding: 10, marginBottom: 12, overflow: 'hidden' },
  chipsTitle: { fontFamily: paFonts.bold, fontSize: 13, color: pa.ink, marginBottom: 6 },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: 6, marginBottom: 10 },
  chip: { borderWidth: 1, borderColor: pa.line, backgroundColor: pa.paper, borderRadius: 999, paddingHorizontal: 12, paddingVertical: 7 },
  chipOn: { backgroundColor: pa.ink, borderColor: pa.ink },
  chipText: { fontFamily: paFonts.bold, fontSize: 12, color: pa.ink },
  ratedTags: { fontFamily: paFonts.regular, fontSize: 12, color: pa.muted, marginTop: 8 },
  helpBox: { borderWidth: 1, borderColor: pa.line, backgroundColor: pa.surface, borderRadius: 16, marginTop: 14 },
  helpRow: { flexDirection: 'row', alignItems: 'center', gap: 10, padding: 14 },
  helpText: { flex: 1, fontFamily: paFonts.bold, fontSize: 14, color: pa.ink },
  mapPill: { position: 'absolute', top: 14, left: 14, flexDirection: 'row', alignItems: 'center', gap: 7, backgroundColor: '#fff', borderRadius: 999, paddingHorizontal: 13, paddingVertical: 8, maxWidth: '75%', ...paShadow },
  mapDot: { width: 8, height: 8, borderRadius: 4 },
  mapPillText: { fontFamily: paFonts.bold, fontSize: 13, color: pa.ink },
  sheet: { backgroundColor: pa.surface, borderTopLeftRadius: 26, borderTopRightRadius: 26, marginTop: -26, paddingHorizontal: 20, paddingTop: 10, paddingBottom: 20, minHeight: 400, ...paShadow, shadowOffset: { width: 0, height: -6 } },
  grabber: { alignSelf: 'center', width: 44, height: 5, borderRadius: 3, backgroundColor: pa.line, marginBottom: 14 },
  etaRow: { flexDirection: 'row', alignItems: 'flex-start', gap: 12, marginBottom: 14 },
  eta: { fontFamily: paFonts.black, fontSize: 30, letterSpacing: -0.8, color: pa.ink },
  etaSub: { fontFamily: paFonts.medium, fontSize: 13, color: pa.muted, marginTop: 2 },
  livePill: { borderRadius: 999, paddingHorizontal: 11, paddingVertical: 5, marginTop: 8 },
  livePillText: { fontFamily: paFonts.black, fontSize: 12 },
  driverCard: { flexDirection: 'row', alignItems: 'center', gap: 12, borderWidth: 1, borderColor: pa.line, borderRadius: 18, padding: 12, marginBottom: 12 },
  typePill: { backgroundColor: pa.ink, borderRadius: 999, paddingHorizontal: 14, paddingVertical: 9 },
  typePillText: { fontFamily: paFonts.bold, fontSize: 13, color: '#fff' },
  fareRow: { flexDirection: 'row', alignItems: 'center', gap: 12, marginBottom: 14 },
  fareLabel: { fontFamily: paFonts.black, fontSize: 11, letterSpacing: 1.4, textTransform: 'uppercase', color: pa.muted },
  shareBtn: { backgroundColor: pa.signal, borderRadius: 999, paddingHorizontal: 24, paddingVertical: 13, shadowColor: '#D0211C', shadowOpacity: 0.28, shadowRadius: 10, shadowOffset: { width: 0, height: 5 }, elevation: 4 },
  shareText: { fontFamily: paFonts.black, fontSize: 14, color: '#fff' },
  tripLineRow: { flexDirection: 'row', alignItems: 'center', gap: 10, marginBottom: 8 },
  tripDot: { width: 10, height: 10, borderRadius: 5 },
  pinBox: { backgroundColor: pa.beaconWash, borderWidth: 1, borderColor: pa.beaconLine, borderRadius: 16, padding: 12, alignItems: 'center', marginBottom: 14 },
  pinLabel: { fontFamily: paFonts.bold, fontSize: 12, color: pa.inkSoft },
  pin: { fontFamily: paFonts.black, fontSize: 30, letterSpacing: 8, color: pa.ink, marginTop: 4 },
  driverRow: { flexDirection: 'row', gap: 12, alignItems: 'center', marginBottom: 12 },
  driverName: { fontFamily: paFonts.black, fontSize: 15, color: pa.ink },
  driverMeta: { fontFamily: paFonts.regular, fontSize: 12, color: pa.muted, marginTop: 2 },
  rating: { fontFamily: paFonts.black, fontSize: 15, color: pa.ink },
  actions: { flexDirection: 'row', gap: 8, marginBottom: 14, flexWrap: 'wrap' },
  action: { flexDirection: 'row', alignItems: 'center', gap: 6, borderWidth: 1, borderColor: pa.line, backgroundColor: pa.surface, borderRadius: 999, paddingHorizontal: 14, paddingVertical: 9 },
  actionText: { fontFamily: paFonts.bold, fontSize: 13, color: pa.ink },
  sos: { backgroundColor: pa.sats.red, borderColor: pa.sats.red },
  tripBox: { backgroundColor: pa.paper, borderRadius: 16, padding: 14, marginTop: 4 },
  tripLine: { flex: 1, fontFamily: paFonts.medium, fontSize: 13, color: pa.inkSoft },
  tripFoot: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginTop: 6, borderTopWidth: 1, borderTopColor: pa.lineSoft, paddingTop: 8 },
  tripRef: { fontFamily: paFonts.bold, fontSize: 12, color: pa.muted },
  fare: { fontFamily: paFonts.black, fontSize: 22, color: pa.ink, marginTop: 2 },
  notice: { backgroundColor: '#FBEAEA', borderRadius: 10, padding: 10, marginTop: 12 },
  noticeText: { fontFamily: paFonts.bold, fontSize: 13, color: pa.sats.red },
  rateBox: { backgroundColor: pa.surface, borderWidth: 1, borderColor: pa.line, borderRadius: 16, padding: 14, marginTop: 14 },
  rateTitle: { fontFamily: paFonts.black, fontSize: 16, color: pa.ink, marginBottom: 8 },
  input: { borderWidth: 1, borderColor: pa.line, borderRadius: 10, padding: 10, minHeight: 60, marginBottom: 10, fontFamily: paFonts.regular, color: pa.ink },
});
