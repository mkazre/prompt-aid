import React, { useCallback, useState } from 'react';
import { Alert, Pressable, RefreshControl, ScrollView, StyleSheet, Text, View } from 'react-native';
import { Feather } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useFocusEffect, useNavigation } from '@react-navigation/native';
import { NativeStackNavigationProp } from '@react-navigation/native-stack';
import { api, apiErrorMessage } from '../../api/client';
import { Appointment, DoctorStats } from '../../api/types';
import { PaAvatar, PaBadge, PaCard, PaEmptyState, PaRow, PaSectionLabel, PaWash } from '../../components/pa';
import { PaChipButton, PaStatCell, PaStatGrid } from '../../components/pa/doctor-extras';
import { pa, paFonts, type } from '../../theme';
import { useAuth } from '../../context/AuthContext';
import { DoctorStackParamList } from '../../navigation/DoctorTabs';
import WidgetHost from '../../widgets/WidgetHost';
import CommsHeaderIcons from '../../components/CommsHeaderIcons';
import RunningLateModal from '../../components/RunningLateModal';
import AnnouncementBanner from '../../components/AnnouncementBanner';
import ProviderStatsCard from '../../components/ProviderStatsCard';

type Nav = NativeStackNavigationProp<DoctorStackParamList>;

export default function DoctorDashboardScreen() {
  const insets = useSafeAreaInsets();
  const { user } = useAuth();
  const navigation = useNavigation<Nav>();
  const [stats, setStats] = useState<DoctorStats | null>(null);
  const [today, setToday] = useState<Appointment[]>([]);
  const [loading, setLoading] = useState(false);
  const [updatingId, setUpdatingId] = useState<number | null>(null);
  const [refreshKey, setRefreshKey] = useState(0);
  const [lateOpen, setLateOpen] = useState(false);
  // Rendered widget keys (null while loading) — hardcoded blocks below hide when their widget replaces them.
  const [widgetKeys, setWidgetKeys] = useState<string[] | null>(null);
  const widgetOn = (key: string) => widgetKeys === null || widgetKeys.includes(key);

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const [statsRes, apptRes] = await Promise.all([
        api.get('/doctor/stats'),
        api.get('/doctor/appointments', { params: { date: new Date().toISOString().slice(0, 10) } }),
      ]);
      setStats(statsRes.data);
      setToday(apptRes.data.data);
    } finally {
      setLoading(false);
    }
  }, []);

  useFocusEffect(
    useCallback(() => {
      load();
    }, [load])
  );

  async function updateStatus(id: number, status: string) {
    setUpdatingId(id);
    try {
      await api.post(`/doctor/appointments/${id}/status`, { status });
      await load();
    } catch (e) {
      Alert.alert('Could not update', apiErrorMessage(e));
    } finally {
      setUpdatingId(null);
    }
  }

  function openAppointment(appointment: Appointment) {
    if (appointment.is_callback || appointment.mode === 'callback') {
      (navigation as any).navigate('ConsultHub', { appointmentId: appointment.id }); // root stack screen: consult hub (in-app first, phone fallback)
    } else if (appointment.is_video || appointment.mode === 'video' || appointment.visit_type === 'telemed') {
      navigation.navigate('ConsultRoom', { appointment });
    } else {
      navigation.navigate('DoctorEncounter', { appointment });
    }
  }

  const greeting = (() => {
    const h = new Date().getHours();
    if (h < 12) return 'Good morning';
    if (h < 17) return 'Good afternoon';
    return 'Good evening';
  })();

  const waiting = today.filter((a) => a.status === 'checked_in').length;

  return (
    <ScrollView
      style={styles.container}
      contentContainerStyle={{ paddingHorizontal: 20, paddingTop: insets.top + 14, paddingBottom: 48 }}
      refreshControl={<RefreshControl refreshing={loading} onRefresh={() => { load(); setRefreshKey((k) => k + 1); }} tintColor={pa.signal} />}
    >
      <PaWash />
      <View style={styles.header}>
        <View style={{ flex: 1 }}>
          <Text style={styles.greeting}>{greeting},</Text>
          <Text style={styles.name}>Dr. {user?.name?.replace(/^Dr\.?\s*/i, '')}</Text>
        </View>
        <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}>
          <CommsHeaderIcons showMessages />
          <PaAvatar name={user?.name} size={46} color={pa.navy} />
        </View>
      </View>

      <AnnouncementBanner refreshKey={refreshKey} />

      {user?.doctor_profile && !user.doctor_profile.whatsapp_number ? (
        <Pressable
          onPress={() => (navigation as any).getParent?.()?.navigate('DoctorSettings', { screen: 'DoctorEditProfile' })}
          style={styles.waNudge}
          accessibilityRole="button"
          accessibilityLabel="Add your consult WhatsApp number"
        >
          <Feather name="message-circle" size={18} color="#7A4B00" />
          <View style={{ flex: 1 }}>
            <Text style={styles.waNudgeTitle}>Add your WhatsApp number</Text>
            <Text style={styles.waNudgeText}>Patients can choose a WhatsApp call after you accept an on-demand consult — only when your profile has a consult WhatsApp number.</Text>
          </View>
          <Feather name="chevron-right" size={18} color="#7A4B00" />
        </Pressable>
      ) : null}

      <WidgetHost screen="home" refreshKey={refreshKey} onLoaded={setWidgetKeys} style={{ marginBottom: 16 }} />

      <Pressable onPress={() => setLateOpen(true)} style={styles.lateBtn} accessibilityRole="button" accessibilityLabel="Running late: notify today's patients">
        <Feather name="clock" size={18} color={pa.ink} />
        <View style={{ flex: 1 }}>
          <Text style={styles.lateTitle}>Running late?</Text>
          <Text style={styles.lateSub}>Let today's waiting patients know</Text>
        </View>
        <Feather name="chevron-right" size={18} color={pa.muted} />
      </Pressable>
      <RunningLateModal visible={lateOpen} onClose={() => setLateOpen(false)} />

      {!widgetOn('doctor_total_appointments') ? (
        <PaStatGrid>
          <PaStatCell label="Booked" value={stats?.total_appointments ?? today.length} />
          <PaStatCell label="Waiting" value={waiting} valueColor={waiting > 0 ? pa.signal : pa.ink} />
        </PaStatGrid>
      ) : null}

      {/* Same live numbers as the website dashboard: acceptance, response time, consults, earnings, rating. */}
      <ProviderStatsCard onMoney={() => (navigation as any).navigate('Money')} />

      {widgetOn('doctor_today_appointments') ? null : <PaSectionLabel style={{ marginBottom: 8 }}>Today's appointments</PaSectionLabel>}
      {widgetOn('doctor_today_appointments') ? null : today.length === 0 ? (
        <PaCard><PaEmptyState message="No appointments today." /></PaCard>
      ) : (
        today.map((a) => (
          <PaCard key={a.id} style={{ marginBottom: 10, padding: 0, paddingHorizontal: 16 }}>
            <PaRow
              title={`${a.start_time?.slice(0, 5)} · ${a.patient?.name ?? 'Patient'}`}
              subtitle={a.reason ?? (a.visit_type === 'telemed' ? 'Video' : a.visit_type === 'home' ? 'Home visit' : 'Clinic')}
              right={<PaBadge status={a.status} />}
              onPress={() => openAppointment(a)}
            />
            <View style={styles.actions}>
              {a.status === 'pending' && (
                <PaChipButton title="Confirm" tone="go" loading={updatingId === a.id} onPress={() => updateStatus(a.id, 'confirmed')} />
              )}
              {a.status === 'confirmed' && (
                <PaChipButton title="Check in" loading={updatingId === a.id} onPress={() => updateStatus(a.id, 'checked_in')} />
              )}
              {a.status === 'checked_in' && (
                <PaChipButton title="Complete" tone="go" loading={updatingId === a.id} onPress={() => updateStatus(a.id, 'completed')} />
              )}
              {!['completed', 'cancelled', 'no_show'].includes(a.status) && (
                <PaChipButton title="Cancel" tone="stop" loading={updatingId === a.id} onPress={() => updateStatus(a.id, 'cancelled')} />
              )}
              <PaChipButton title="Message" onPress={() => (navigation as any).navigate('Chat', { appointmentId: a.id, title: a.patient?.name ?? 'Patient' })} />
            </View>
          </PaCard>
        ))
      )}
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  container: { flex: 1, backgroundColor: pa.paper },
  header: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginBottom: 16 },
  greeting: { fontFamily: paFonts.medium, fontSize: 13, color: pa.muted },
  name: { fontFamily: paFonts.black, fontSize: 25, letterSpacing: -0.5, color: pa.ink, marginTop: 1 },
  lateBtn: { flexDirection: 'row', alignItems: 'center', gap: 12, backgroundColor: pa.beaconWash, borderWidth: 1, borderColor: pa.beaconLine, borderRadius: 16, padding: 14, marginBottom: 16 },
  waNudge: { flexDirection: 'row', alignItems: 'center', gap: 12, backgroundColor: '#FFF7E8', borderWidth: 1, borderColor: '#F5C77E', borderRadius: 16, padding: 14, marginBottom: 16 },
  waNudgeTitle: { fontFamily: paFonts.bold, fontSize: 14, color: '#7A4B00' },
  waNudgeText: { fontFamily: paFonts.regular, fontSize: 12, color: '#7A4B00', lineHeight: 17 },
  lateTitle: { fontFamily: paFonts.black, fontSize: 14, color: pa.ink },
  lateSub: { fontFamily: paFonts.regular, fontSize: 12, color: pa.muted, marginTop: 2 },
  actions: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, paddingBottom: 14, paddingTop: 2 },
});
