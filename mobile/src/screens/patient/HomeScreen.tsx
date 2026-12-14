import React, { useCallback, useEffect, useState } from 'react';
import { Image, ImageSourcePropType, Pressable, RefreshControl, ScrollView, StyleSheet, Text, View } from 'react-native';
import { StatusBar } from 'expo-status-bar';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useFocusEffect } from '@react-navigation/native';
import { LinearGradient } from 'expo-linear-gradient';
import { Feather } from '@expo/vector-icons';
import { PaAvatar, PaIcon, PaRow, PaSection, PaTile, PaTone, PaBadge } from '../../components/pa';
import { pa, paFonts, paGradients, paShadow } from '../../theme';
import { api } from '../../api/client';
import { Appointment } from '../../api/types';
import { useAuth } from '../../context/AuthContext';
import CommsHeaderIcons from '../../components/CommsHeaderIcons';
import AnnouncementBanner from '../../components/AnnouncementBanner';
import { TriagePromptModal } from '../../components/pa/triage-extras';
import { navigateForEmergencyAction, openEmergencyLevel } from '../../components/pa/care-extras';
import { FeatureKey, featureOn, useSiteContent } from '../../services/siteContent';
import { fetchActiveRide, RideLike } from '../../services/activeRide';

// The PromptAid Emergency Scale opens once per app session, like the website popup.
let emergencyScaleShown = false;

type Action = { key: string; label: string; icon: PaIcon; tone: PaTone; feature?: FeatureKey; go: (tabs: any, openScale: () => void) => void };

/** "How can we help today?" — the six quick actions from the app design. */
const ACTIONS: Action[] = [
  { key: 'now', label: 'See a doctor now', icon: 'video', tone: 'red', feature: 'doctor_now', go: (t) => t.navigate('Home', { screen: 'InstantConsult', params: { level: 'virtual', auto: false } }) },
  { key: 'book', label: 'Book an appointment', icon: 'calendar', tone: 'blue', go: (t) => t.navigate('Care', { screen: 'FindCare', params: { group: 'all' } }) },
  { key: 'ride', label: 'Book a shuttle', icon: 'truck', tone: 'amber', feature: 'shuttle', go: (t) => t.navigate('Rides', { screen: 'ShuttleRequest' }) },
  { key: 'shop', label: 'Order medicine', icon: 'shopping-bag', tone: 'green', feature: 'shop', go: (t) => t.navigate('Pharmacy', { screen: 'Shop' }) },
  { key: 'labs', label: 'Lab results', icon: 'droplet', tone: 'blue', go: (t) => t.navigate('Profile', { screen: 'LabResults', initial: false }) },
  { key: 'triage', label: 'Emergency triage', icon: 'alert-triangle', tone: 'red', go: (_t, openScale) => openScale() },
];

type Service = { key: string; title: string; text: string; image: ImageSourcePropType; feature?: FeatureKey; go: (tabs: any) => void };

/** Service cards with the home artwork (assets/home) — now a swipeable strip under the quick actions. */
const SERVICES: Service[] = [
  { key: 'doctors', title: 'Doctors & specialists', text: 'Find professionals and book consultations.', image: require('../../../assets/home/doctors.jpg'), go: (t) => t.navigate('Care', { screen: 'FindCare', params: { group: 'all' } }) },
  { key: 'transport', title: 'Patient transport', text: 'A shuttle to and from your care.', image: require('../../../assets/home/transport.jpg'), feature: 'shuttle', go: (t) => t.navigate('Rides', { screen: 'ShuttleRequest' }) },
  { key: 'clinics', title: 'Clinics & facilities', text: 'Healthcare facilities near you.', image: require('../../../assets/home/clinics.jpg'), go: (t) => t.navigate('Care', { screen: 'Clinics' }) },
  { key: 'pharmacy', title: 'Pharmacy', text: 'Order medicine, send your scripts.', image: require('../../../assets/home/pharmacy.jpg'), feature: 'shop', go: (t) => t.navigate('Pharmacy', { screen: 'Shop' }) },
  { key: 'laboratory', title: 'Laboratory', text: 'Diagnostic testing facilities.', image: require('../../../assets/home/laboratory.jpg'), feature: 'labs', go: (t) => t.navigate('Care', { screen: 'FindCare', params: { group: 'laboratories' } }) },
  { key: 'radiology', title: 'Radiology', text: 'Imaging and diagnostic centres.', image: require('../../../assets/home/radiology.jpg'), feature: 'labs', go: (t) => t.navigate('Care', { screen: 'FindCare', params: { group: 'radiology' } }) },
];

/**
 * Patient home (app design "Your care, one tap away"): greeting + avatar,
 * the navy next-appointment card, six quick actions, the live shuttle and
 * the service strip. The Emergency Scale still opens once per session.
 */
export default function HomeScreen({ navigation }: any) {
  const insets = useSafeAreaInsets();
  const { user } = useAuth();
  const content = useSiteContent();
  const [scaleOpen, setScaleOpen] = useState(false);
  const [refreshKey, setRefreshKey] = useState(0);
  const [next, setNext] = useState<Appointment | null | undefined>(undefined);
  const [ride, setRide] = useState<RideLike | null>(null);
  const tabs = navigation.getParent?.() ?? navigation;

  useEffect(() => {
    if (!emergencyScaleShown) {
      emergencyScaleShown = true;
      setScaleOpen(true);
    }
  }, []);

  const load = useCallback(() => {
    api
      .get('/appointments')
      .then(({ data }) => {
        const today = localDate(new Date());
        const upcoming = ((data?.data ?? []) as Appointment[])
          .filter((a) => !['completed', 'cancelled', 'no_show'].includes(a.status) && a.date >= today)
          .sort((a, b) => (a.date + (a.start_time ?? '')).localeCompare(b.date + (b.start_time ?? '')));
        setNext(upcoming[0] ?? null);
      })
      .catch(() => setNext((prev) => prev ?? null));
    if (featureOn(content, 'shuttle')) fetchActiveRide().then(setRide).catch(() => undefined);
  }, [content]);

  useFocusEffect(useCallback(() => { load(); }, [load, refreshKey]));

  const actions = ACTIONS.filter((a) => !a.feature || featureOn(content, a.feature));
  const services = SERVICES.filter((s) => !s.feature || featureOn(content, s.feature));
  const rows: Action[][] = [];
  for (let i = 0; i < actions.length; i += 3) rows.push(actions.slice(i, i + 3));
  const openScale = () => setScaleOpen(true);

  return (
    <View style={styles.page}>
      <StatusBar style="dark" />
      {/* Soft wash behind the header, like the design's pastel backdrop. */}
      <LinearGradient colors={['#E8EEFC', '#F5F7FB']} style={[StyleSheet.absoluteFill, { height: 260 }]} />
      <ScrollView
        contentContainerStyle={{ paddingHorizontal: PAD, paddingTop: insets.top + 12, paddingBottom: 36 }}
        refreshControl={<RefreshControl refreshing={false} onRefresh={() => setRefreshKey((k) => k + 1)} />}
      >
        <View style={styles.header}>
          <View style={{ flex: 1, marginRight: 10 }}>
            <Text style={styles.hello}>Good {timeOfDay()}</Text>
            <Text style={styles.name} numberOfLines={1}>{user?.name ?? 'Welcome'}</Text>
          </View>
          <CommsHeaderIcons showMessages />
          <Pressable onPress={() => tabs.navigate('Profile', { screen: 'ProfileHome', initial: false })} accessibilityLabel="Profile" hitSlop={8} style={{ marginLeft: 10 }}>
            <PaAvatar name={user?.name} size={46} color={pa.navy} />
          </Pressable>
        </View>

        {/* Admin notices (only when one is live). */}
        <AnnouncementBanner refreshKey={refreshKey} />

        <TriagePromptModal
          visible={scaleOpen}
          onDismiss={() => setScaleOpen(false)}
          onAction={(action) => navigateForEmergencyAction(navigation, action)}
          onLevel={(level) => openEmergencyLevel(navigation, level)}
        />

        <NextAppointmentCard
          appt={next}
          onOpen={() => tabs.navigate('Profile', { screen: 'Appointments', initial: false })}
          onJoin={(a) => navigation.navigate('ConsultRoom', { appointment: a })}
          onBook={() => tabs.navigate('Care', { screen: 'FindCare', params: { group: 'all' } })}
        />

        <PaSection title="How can we help today?" style={{ marginTop: 24 }} />
        {rows.map((row, i) => (
          <View key={i} style={styles.tileRow}>
            {row.map((a) => (
              <PaTile key={a.key} icon={a.icon} tone={a.tone} label={a.label} onPress={() => a.go(tabs, openScale)} />
            ))}
            {Array.from({ length: 3 - row.length }).map((_, k) => <View key={`f${k}`} style={{ flex: 1 }} />)}
          </View>
        ))}

        {ride ? (
          <PaRow
            card
            icon="truck"
            tone="amber"
            title={ride.dropoff_address ? `Shuttle to ${shortPlace(ride.dropoff_address)}` : 'Your shuttle'}
            subtitle={
              ride.scheduled_for && new Date(ride.scheduled_for).getTime() > Date.now()
                ? `${new Date(ride.scheduled_for).toLocaleString('en-ZA', { weekday: 'short', day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' })} pickup`
                : `${headline(String(ride.status ?? 'requested'))}${ride.eta_minutes ? ` · ETA ${ride.eta_minutes} min` : ''}`
            }
            right={<PaBadge tone={ride.status === 'driver_enroute' || ride.status === 'in_progress' ? 'stop' : 'go'} label={ride.status === 'driver_enroute' || ride.status === 'in_progress' ? 'Live' : 'Booked'} />}
            onPress={() => tabs.navigate('Rides', { screen: 'RideTrack', params: { rideId: ride.id } })}
            style={{ marginTop: 4 }}
          />
        ) : null}

        {services.length ? (
          <>
            <PaSection title="Explore services" style={{ marginTop: 20 }} />
            <ScrollView horizontal showsHorizontalScrollIndicator={false} style={{ marginHorizontal: -PAD }} contentContainerStyle={{ paddingHorizontal: PAD, gap: 12, paddingBottom: 6 }}>
              {services.map((s) => (
                <Pressable key={s.key} onPress={() => s.go(tabs)} style={({ pressed }) => [styles.svc, pressed && { opacity: 0.9 }]} accessibilityRole="button" accessibilityLabel={s.title}>
                  <Image source={s.image} style={styles.svcImg} resizeMode="cover" />
                  <View style={{ padding: 12 }}>
                    <Text style={styles.svcTitle} numberOfLines={1}>{s.title}</Text>
                    <Text style={styles.svcText} numberOfLines={2}>{s.text}</Text>
                  </View>
                </Pressable>
              ))}
            </ScrollView>
          </>
        ) : null}
      </ScrollView>
    </View>
  );
}

/** Navy gradient card: next visit with the doctor, time and Join call / View. */
function NextAppointmentCard({ appt, onOpen, onJoin, onBook }: { appt: Appointment | null | undefined; onOpen: () => void; onJoin: (a: Appointment) => void; onBook: () => void }) {
  if (appt === undefined) return <View style={[styles.apptCard, { height: 150, backgroundColor: pa.navy }]} />;
  const isToday = appt ? appt.date === localDate(new Date()) : false;
  const video = appt?.visit_type === 'telemed';
  const kind = appt ? ({ clinic: 'In person', telemed: 'Video consult', home: 'Home visit', phone: 'Phone call' } as const)[appt.visit_type] ?? 'Visit' : '';
  return (
    <Pressable onPress={appt ? onOpen : onBook} style={({ pressed }) => [styles.apptCard, pressed && { opacity: 0.95 }]}>
      <LinearGradient colors={paGradients.navy as unknown as [string, string]} start={{ x: 0, y: 0 }} end={{ x: 1, y: 1 }} style={styles.apptInner}>
        <View style={styles.bubble} />
        <View style={styles.apptTop}>
          <Text style={styles.eyebrow}>{appt ? 'Next appointment' : 'No upcoming visits'}</Text>
          {appt ? (
            <View style={styles.dayPill}>
              <Text style={styles.dayPillText}>{isToday ? 'Today' : dayLabel(appt.date)}</Text>
            </View>
          ) : null}
        </View>
        {appt ? (
          <>
            <View style={styles.docRow}>
              <PaAvatar name={appt.doctor?.name ?? 'Doctor'} size={48} color={pa.signal} />
              <View style={{ flex: 1 }}>
                <Text style={styles.docName} numberOfLines={1}>{appt.doctor?.name ?? 'Your doctor'}</Text>
                <Text style={styles.docSub} numberOfLines={1}>{[appt.doctor?.specialization, kind].filter(Boolean).join(' · ')}</Text>
              </View>
            </View>
            <View style={styles.apptFoot}>
              <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8, flex: 1 }}>
                <Feather name="clock" size={16} color={pa.beacon} />
                <Text style={styles.time}>
                  {appt.start_time?.slice(0, 5)}
                  {appt.end_time ? ` – ${appt.end_time.slice(0, 5)}` : ''}
                </Text>
              </View>
              {video && appt.can_join_video ? (
                <Pressable onPress={() => onJoin(appt)} style={styles.joinBtn} hitSlop={6}>
                  <Text style={styles.joinText}>Join call</Text>
                </Pressable>
              ) : (
                <View style={styles.viewBtn}>
                  <Text style={styles.viewText}>View</Text>
                </View>
              )}
            </View>
          </>
        ) : (
          <View style={[styles.apptFoot, { marginTop: 8 }]}>
            <Text style={[styles.docSub, { flex: 1, fontSize: 14 }]}>Book a doctor, clinic or video consult in a few taps.</Text>
            <View style={styles.joinBtn}>
              <Text style={styles.joinText}>Book now</Text>
            </View>
          </View>
        )}
      </LinearGradient>
    </Pressable>
  );
}

const PAD = 20;

function timeOfDay() {
  const h = new Date().getHours();
  if (h < 12) return 'morning';
  if (h < 18) return 'afternoon';
  return 'evening';
}

function localDate(d: Date) {
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

function dayLabel(iso: string) {
  const d = new Date(`${iso}T00:00:00`);
  const tomorrow = new Date();
  tomorrow.setDate(tomorrow.getDate() + 1);
  if (localDate(tomorrow) === iso) return 'Tomorrow';
  return d.toLocaleDateString('en-ZA', { weekday: 'short', day: 'numeric', month: 'short' });
}

function shortPlace(address: string) {
  return address.split(',')[0].trim();
}

function headline(s: string) {
  return s.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());
}

const styles = StyleSheet.create({
  page: { flex: 1, backgroundColor: pa.paper },
  header: { flexDirection: 'row', alignItems: 'center', marginBottom: 18 },
  hello: { fontFamily: paFonts.medium, fontSize: 13, color: pa.muted },
  name: { fontFamily: paFonts.black, fontSize: 25, letterSpacing: -0.5, color: pa.ink, marginTop: 1 },
  apptCard: { borderRadius: 22, overflow: 'hidden', ...paShadow, shadowOpacity: 0.18, shadowRadius: 18 },
  apptInner: { padding: 18 },
  bubble: { position: 'absolute', right: -50, top: -60, width: 180, height: 180, borderRadius: 90, backgroundColor: 'rgba(255,255,255,0.06)' },
  apptTop: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' },
  eyebrow: { fontFamily: paFonts.black, fontSize: 11, letterSpacing: 1.6, textTransform: 'uppercase', color: pa.beacon },
  dayPill: { backgroundColor: '#E3F6EE', borderRadius: 999, paddingHorizontal: 10, paddingVertical: 4 },
  dayPillText: { fontFamily: paFonts.black, fontSize: 11, color: pa.go },
  docRow: { flexDirection: 'row', alignItems: 'center', gap: 14, marginTop: 16 },
  docName: { fontFamily: paFonts.black, fontSize: 17, color: '#fff' },
  docSub: { fontFamily: paFonts.medium, fontSize: 12.5, color: 'rgba(255,255,255,0.78)', marginTop: 2 },
  apptFoot: { flexDirection: 'row', alignItems: 'center', gap: 12, marginTop: 18 },
  time: { fontFamily: paFonts.black, fontSize: 15, color: '#fff' },
  joinBtn: { backgroundColor: pa.signal, borderRadius: 999, paddingHorizontal: 20, paddingVertical: 10, shadowColor: '#000', shadowOpacity: 0.25, shadowRadius: 8, shadowOffset: { width: 0, height: 4 }, elevation: 4 },
  joinText: { fontFamily: paFonts.black, fontSize: 13.5, color: '#fff' },
  viewBtn: { backgroundColor: 'rgba(255,255,255,0.14)', borderRadius: 999, paddingHorizontal: 18, paddingVertical: 9 },
  viewText: { fontFamily: paFonts.bold, fontSize: 13, color: '#fff' },
  tileRow: { flexDirection: 'row', gap: 12, marginBottom: 12 },
  svc: { width: 168, backgroundColor: pa.surface, borderRadius: 18, borderWidth: 1, borderColor: pa.line, overflow: 'hidden', ...paShadow, shadowOpacity: 0.05 },
  svcImg: { width: 168, height: 100 },
  svcTitle: { fontFamily: paFonts.black, fontSize: 14, color: pa.ink },
  svcText: { fontFamily: paFonts.regular, fontSize: 12, lineHeight: 16, color: pa.muted, marginTop: 3 },
});
