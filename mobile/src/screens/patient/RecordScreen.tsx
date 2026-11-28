import React, { useCallback, useMemo, useState } from 'react';
import { RefreshControl, ScrollView, StyleSheet, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useFocusEffect } from '@react-navigation/native';
import { api } from '../../api/client';
import { LabRequest, Order } from '../../api/types';
import { PaBadge, PaRow } from '../../components/pa';
import { getHealthConfig, HealthConfig } from '../../api/health';
import { FeatherName, HealthLinkRow } from '../../components/HealthUI';
import { useAuth } from '../../context/AuthContext';
import { pa, paFonts, type } from '../../theme';
import WidgetHost from '../../widgets/WidgetHost';
import { LogoutButton } from '../../components/AccountTiles';

interface TimelineEntry {
  key: string;
  title: string;
  date: string;
  sortAt: string;
}

/**
 * Patient record home — matches `record.html`. Aggregates lab requests
 * (`GET /lab-requests`) and pharmacy orders (`GET /orders`) into a single
 * timeline, and surfaces allergies / chronic conditions already captured
 * on the patient profile as alert chips.
 */
export default function RecordScreen({ navigation }: any) {
  const insets = useSafeAreaInsets();
  const { user } = useAuth();
  const [labRequests, setLabRequests] = useState<LabRequest[]>([]);
  const [orders, setOrders] = useState<Order[]>([]);
  const [loading, setLoading] = useState(false);
  const [refreshKey, setRefreshKey] = useState(0);
  const [health, setHealth] = useState<HealthConfig | null>(null);
  const [widgetKeys, setWidgetKeys] = useState<string[] | null>(null);

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const [labRes, orderRes] = await Promise.all([api.get('/lab-requests'), api.get('/orders')]);
      setLabRequests(labRes.data.data);
      setOrders(orderRes.data.data);
    } finally {
      setLoading(false);
    }
  }, []);

  useFocusEffect(useCallback(() => { load(); getHealthConfig().then(setHealth).catch(() => {}); }, [load]));

  const newResultsCount = labRequests.filter((r) => r.status === 'completed' && (r.results?.length ?? 0) > 0).length;
  const activeOrders = orders.filter((o) => !['delivered', 'cancelled'].includes(o.status)).length;
  const outstandingLabel = activeOrders > 0 ? `${activeOrders} active order${activeOrders === 1 ? '' : 's'}` : 'No active orders';

  const profile = user?.patient_profile;
  const alerts = useMemo(() => {
    const list: string[] = [];
    if (profile?.allergies) list.push(...profile.allergies.split(',').map((s) => s.trim()).filter(Boolean));
    if (profile?.chronic_conditions) list.push(...profile.chronic_conditions.split(',').map((s) => s.trim()).filter(Boolean));
    return list;
  }, [profile]);

  const timeline = useMemo<TimelineEntry[]>(() => {
    const entries: TimelineEntry[] = [];
    labRequests.forEach((r) => {
      entries.push({
        key: `lab-${r.id}`,
        title: `Lab request · ${r.doctor?.name ?? r.request_ref}`,
        date: formatDate(r.requested_at),
        sortAt: r.requested_at,
      });
    });
    orders.forEach((o) => {
      entries.push({
        key: `order-${o.id}`,
        title: `Order ${o.order_no} · ${o.pharmacy?.name ?? 'Pharmacy'}`,
        date: formatDate(o.created_at),
        sortAt: o.created_at,
      });
    });
    return entries.sort((a, b) => (a.sortAt < b.sortAt ? 1 : -1)).slice(0, 10);
  }, [labRequests, orders]);

  return (
    <ScrollView
      style={styles.container}
      contentContainerStyle={{ padding: 16, paddingTop: insets.top + 16, paddingBottom: 40 }}
      refreshControl={<RefreshControl refreshing={loading} onRefresh={() => { load(); setRefreshKey((k) => k + 1); }} />}
    >
      <Text style={[type.h2, { marginBottom: 12 }]}>My record</Text>

      <WidgetHost screen="record" refreshKey={refreshKey} onLoaded={setWidgetKeys} style={{ marginBottom: 16 }} />

      {/* The health-summary widget already shows these chips. */}
      {widgetKeys !== null && !widgetKeys.includes('record_health_summary') && alerts.length > 0 && (
        <View style={styles.alertCard}>
          <Text style={styles.alertLabel}>Alerts</Text>
          <View style={styles.alertRow}>
            {alerts.map((a) => (
              <PaBadge key={a} tone="stop" label={a} />
            ))}
          </View>
        </View>
      )}

      {health ? (
        <>
          <Text style={styles.sectionLabel}>My health</Text>
          {([
            ['medical_id', 'MedicalId', 'heart', '#D0211C', 'Medical ID', 'Blood group, allergies, emergency info'],
            ['medications', 'Medications', 'package', '#1F7A4C', 'Medications', 'Doses, reminders and taken log'],
            ['vitals', 'Vitals', 'activity', '#6A4C93', 'Vitals tracker', 'Blood pressure, glucose, weight and more'],
            ['favourites', 'MyDoctors', 'star', '#B4520F', 'My doctors', 'Saved doctors, quick Book'],
            ['family', 'FamilyMembers', 'users', '#1F4E7A', 'Family members', 'Dependants and their details'],
          ] as [keyof HealthConfig['features'], string, FeatherName, string, string, string][])
            .filter(([f]) => health.features[f])
            .map(([f, screen, icon, color, title, sub]) => (
              <HealthLinkRow key={f} icon={icon} color={color} title={title} subtitle={sub} onPress={() => navigation.navigate(screen)} />
            ))}
          <Text style={styles.sectionLabel}>Care</Text>
        </>
      ) : null}
      <PaRow
        title="Results"
        subtitle={newResultsCount ? `${newResultsCount} new` : 'No new results'}
        right={newResultsCount ? <PaBadge tone="go" label={`${newResultsCount} new`} /> : undefined}
        onPress={() => navigation.navigate('LabResults')}
      />
      <PaRow
        title="Saved places"
        subtitle="Home, Work and places for quick shuttle booking"
        onPress={() => navigation.navigate('SavedPlaces')}
      />
      <PaRow
        title="Prescriptions & orders"
        subtitle={outstandingLabel}
        right={<PaBadge tone="wait" label="Order" />}
        onPress={() => navigation.navigate('Orders')}
      />
      <PaRow
        title="Invoices & claims"
        subtitle="View balances and pay"
        right={<PaBadge tone="stop" label="Pay" />}
        onPress={() => navigation.navigate('Invoices')}
      />
      <PaRow title="Profile & sharing" subtitle="Personal details, scheme, sharing" onPress={() => navigation.navigate('ProfileHome')} />
      <PaRow title="Invite friends" subtitle="Share your referral code" onPress={() => navigation.navigate('Referrals')} />
      <PaRow title="Help & support" subtitle="FAQs, contact support, your tickets" onPress={() => navigation.navigate('Support')} />

      <Text style={styles.sectionLabel}>Timeline</Text>
      {timeline.length === 0 && !loading ? (
        <Text style={styles.empty}>Nothing here yet — your consultations, results and orders will show up here.</Text>
      ) : (
        timeline.map((entry) => <PaRow key={entry.key} title={entry.title} subtitle={entry.date} />)
      )}

      {/* Profile tab landing: Log out always ends the screen. */}
      <LogoutButton style={{ marginTop: 28 }} />
    </ScrollView>
  );
}

function formatDate(iso?: string | null) {
  if (!iso) return '—';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return iso;
  return d.toLocaleDateString('en-ZA', { day: '2-digit', month: 'short' });
}

const styles = StyleSheet.create({
  container: { flex: 1, backgroundColor: pa.paper },
  alertCard: { backgroundColor: pa.surface, borderWidth: 1, borderColor: pa.line, borderRadius: 2, padding: 16, marginBottom: 8 },
  alertLabel: { fontFamily: paFonts.black, fontSize: 11, letterSpacing: 1.2, textTransform: 'uppercase', color: pa.muted, marginBottom: 8 },
  alertRow: { flexDirection: 'row', flexWrap: 'wrap', gap: 6 },
  sectionLabel: { fontFamily: paFonts.black, fontSize: 11, letterSpacing: 1.4, textTransform: 'uppercase', color: pa.muted, marginTop: 18, marginBottom: 8 },
  empty: { fontFamily: paFonts.regular, fontSize: 13, color: pa.muted, paddingVertical: 12 },
});
