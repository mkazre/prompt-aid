import React, { useCallback, useMemo, useState } from 'react';
import { Linking, Pressable, RefreshControl, ScrollView, StyleSheet, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useFocusEffect } from '@react-navigation/native';
import { api } from '../../api/client';
import { LabRequest, Order } from '../../api/types';
import { PaBadge, PaBanner, PaRow, PaSection, PaTitle } from '../../components/pa';
import { TriagePromptModal } from '../../components/pa/triage-extras';
import { navigateForEmergencyAction, openEmergencyLevel } from '../../components/pa/care-extras';
import { getHealthConfig, HealthConfig } from '../../api/health';
import { FeatherName, HealthLinkRow } from '../../components/HealthUI';
import { useAuth } from '../../context/AuthContext';
import { pa, paFonts } from '../../theme';
import WidgetHost from '../../widgets/WidgetHost';
import { LogoutButton } from '../../components/AccountTiles';
import FeedbackPromptCard from '../../components/FeedbackPromptCard';
import { featureOn, useSiteContent, websiteUrl } from '../../services/siteContent';
import { Appointment } from '../../api/types';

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
  const [nextAppt, setNextAppt] = useState<Appointment | null>(null);
  const content = useSiteContent();

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const [labRes, orderRes, apptRes] = await Promise.all([
        api.get('/lab-requests'),
        api.get('/orders'),
        api.get('/appointments').catch(() => ({ data: { data: [] } })),
      ]);
      setLabRequests(labRes.data.data);
      setOrders(orderRes.data.data);
      // Next upcoming visit for the Appointments row (was the home page's "Next appointment" card).
      const today = new Date().toISOString().slice(0, 10);
      const upcoming = ((apptRes.data?.data ?? []) as Appointment[])
        .filter((a) => !['completed', 'cancelled', 'no_show'].includes(a.status) && a.date >= today)
        .sort((a, b) => (a.date + (a.start_time ?? '')).localeCompare(b.date + (b.start_time ?? '')));
      setNextAppt(upcoming[0] ?? null);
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

  const [scaleOpen, setScaleOpen] = useState(false);
  const recentLabs = useMemo(() => [...labRequests].sort((a, b) => (a.requested_at < b.requested_at ? 1 : -1)).slice(0, 3), [labRequests]);
  const recentOrders = useMemo(() => [...orders].sort((a, b) => (a.created_at < b.created_at ? 1 : -1)).slice(0, 2), [orders]);

  return (
    <ScrollView
      style={styles.container}
      contentContainerStyle={{ paddingHorizontal: 20, paddingTop: insets.top + 14, paddingBottom: 40 }}
      refreshControl={<RefreshControl refreshing={loading} onRefresh={() => { load(); setRefreshKey((k) => k + 1); }} />}
    >
      <PaTitle title="My health record" />

      <TriagePromptModal
        visible={scaleOpen}
        onDismiss={() => setScaleOpen(false)}
        onAction={(a) => navigateForEmergencyAction(navigation, a)}
        onLevel={(l) => openEmergencyLevel(navigation, l)}
      />
      <PaBanner title="Emergency triage" subtitle="Answer a few questions and get clear next steps" onPress={() => setScaleOpen(true)} style={{ marginBottom: 6 }} />

      {/* Sales agents and business customers: their portals from the website, in the app. */}
      {user?.features?.agent || user?.features?.business ? (
        <View style={styles.portals}>
          {user?.features?.agent ? (
            <Pressable style={styles.portal} onPress={() => navigation.navigate('AgentPortal')}>
              <Text style={styles.portalK}>Sales agent</Text>
              <Text style={styles.portalT}>Referrals & commission</Text>
            </Pressable>
          ) : null}
          {user?.features?.business ? (
            <Pressable style={styles.portal} onPress={() => navigation.navigate('BusinessPortal')}>
              <Text style={styles.portalK}>Business account</Text>
              <Text style={styles.portalT}>Contracts, invoices & projects</Text>
            </Pressable>
          ) : null}
        </View>
      ) : null}

      <View style={{ height: 12 }} />
      <FeedbackPromptCard navigation={navigation} refreshKey={refreshKey} />

      {/* Widgets the admin puts on the patient "Home" screen now show here (the home page is cards only). */}
      <WidgetHost screen="home" refreshKey={refreshKey} style={{ marginBottom: 12 }} />
      <WidgetHost screen="record" refreshKey={refreshKey} onLoaded={setWidgetKeys} style={{ marginBottom: 4 }} />

      {/* The health-summary widget already shows these chips. */}
      {widgetKeys !== null && !widgetKeys.includes('record_health_summary') && alerts.length > 0 && (
        <View style={styles.alertCard}>
          <Text style={styles.alertLabel}>Allergies & conditions</Text>
          <View style={styles.alertRow}>
            {alerts.map((a) => (
              <PaBadge key={a} tone="stop" label={a} />
            ))}
          </View>
        </View>
      )}

      <PaSection title="Lab & diagnostics" action={labRequests.length ? 'See all' : undefined} onAction={() => navigation.navigate('LabResults')} />
      {recentLabs.length ? (
        recentLabs.map((r) => (
          <PaRow
            key={r.id}
            card
            icon="droplet"
            tone="blue"
            title={r.items?.length ? r.items.map((i) => i.test_name).slice(0, 2).join(', ') : `Lab request ${r.request_ref}`}
            subtitle={`${r.third_party?.company_name ?? r.doctor?.name ?? r.request_ref} · ${formatDate(r.requested_at)}`}
            right={<LabPill status={r.status} hasResults={(r.results?.length ?? 0) > 0} />}
            onPress={() => navigation.navigate('LabResults')}
          />
        ))
      ) : (
        <PaRow card icon="droplet" tone="blue" title="Lab results" subtitle={loading ? 'Loading…' : 'No lab requests yet'} onPress={() => navigation.navigate('LabResults')} />
      )}
      {newResultsCount ? <Text style={styles.hint}>{newResultsCount} result{newResultsCount === 1 ? '' : 's'} ready to view</Text> : null}

      <PaSection title="Prescriptions & invoices" action={orders.length ? 'See all' : undefined} onAction={() => navigation.navigate('Orders')} />
      {recentOrders.map((o) => (
        <PaRow
          key={o.id}
          card
          icon="package"
          tone="green"
          title={`Order ${o.order_no}`}
          subtitle={`${o.pharmacy?.name ?? 'Pharmacy'} · R ${Number(o.total).toFixed(2)}`}
          right={<PaBadge status={o.status === 'delivered' ? 'completed' : o.status} label={headline(o.status)} />}
          onPress={() => navigation.navigate('Orders')}
        />
      ))}
      <PaRow card icon="clipboard" tone="green" title="Prescriptions & orders" subtitle={outstandingLabel} onPress={() => navigation.navigate('Orders')} />
      <PaRow card icon="shield" tone="blue" title="Invoices & claims" subtitle="View balances and pay" right={<PaBadge tone="stop" label="Pay" />} onPress={() => navigation.navigate('Invoices')} />

      {health ? (
        <>
          <PaSection title="My health" />
          {([
            ['medical_id', 'MedicalId', 'heart', '#D0211C', 'Medical ID', 'Blood group, allergies, emergency info'],
            ['medications', 'Medications', 'package', '#12805C', 'Medications', 'Doses, reminders and taken log'],
            ['vitals', 'Vitals', 'activity', '#7C3AED', 'Vitals tracker', 'Blood pressure, glucose, weight and more'],
            ['favourites', 'MyDoctors', 'star', '#C98A00', 'My doctors', 'Saved doctors, quick Book'],
            ['family', 'FamilyMembers', 'users', '#2563EB', 'Family members', 'Dependants and their details'],
          ] as [keyof HealthConfig['features'], string, FeatherName, string, string, string][])
            .filter(([f]) => health.features[f])
            .map(([f, screen, icon, color, title, sub]) => (
              <HealthLinkRow key={f} icon={icon} color={color} title={title} subtitle={sub} onPress={() => navigation.navigate(screen)} />
            ))}
        </>
      ) : null}

      <PaSection title="Care" />
      <PaRow
        card
        icon="calendar"
        tone="red"
        title="Appointments"
        subtitle={nextAppt ? `Next: ${nextAppt.doctor?.name ?? 'Doctor'} · ${nextAppt.date} ${nextAppt.start_time?.slice(0, 5) ?? ''}` : 'Upcoming and past visits'}
        right={nextAppt ? <PaBadge tone="go" label="Upcoming" /> : undefined}
        onPress={() => navigation.navigate('Appointments')}
      />
      <PaRow card icon="map-pin" tone="amber" title="Saved places" subtitle="Home, Work and places for quick shuttle booking" onPress={() => navigation.navigate('SavedPlaces')} />

      <PaSection title="Account" />
      <PaRow card icon="user" tone="navy" title="Profile & sharing" subtitle="Personal details, scheme, sharing" onPress={() => navigation.navigate('ProfileHome')} />
      <PaRow card icon="layers" tone="violet" title="Plans & subscriptions" subtitle="Pause, resume or cancel" onPress={() => navigation.navigate('Subscriptions')} />
      <PaRow card icon="lock" tone="grey" title="Privacy & my data" subtitle="Consents, copy of my data, who opened my record" onPress={() => navigation.navigate('Privacy')} />
      <PaRow card icon="gift" tone="red" title="Invite friends" subtitle="Share your referral code" onPress={() => navigation.navigate('Referrals')} />
      <PaRow card icon="help-circle" tone="blue" title="Help & support" subtitle="FAQs, contact support, your tickets" onPress={() => navigation.navigate('Support')} />

      {/* Discover (moved here from the home page): topic of the month + why Prompt Aid. */}
      {(content.topic && featureOn(content, 'topic')) || content.benefits.length ? <PaSection title="Discover" /> : null}
      {content.topic && featureOn(content, 'topic') ? (
        <View style={styles.topicCard}>
          <Text style={styles.topicEyebrow}>{content.home.topic_heading}</Text>
          <Text style={styles.topicTitle}>{content.topic.title ?? 'A new health topic is coming soon.'}</Text>
          <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginTop: 12 }}>
            <Pressable style={styles.topicBtn} onPress={() => Linking.openURL(content.topic!.url)}>
              <Text style={styles.topicBtnText}>{content.home.topic_read_label}</Text>
            </Pressable>
            {featureOn(content, 'testimonials') ? (
              <Pressable style={styles.topicGhost} onPress={() => Linking.openURL(content.topic!.testimonial_url)}>
                <Text style={styles.topicGhostText}>{content.home.topic_testimonial_label}</Text>
              </Pressable>
            ) : null}
          </View>
        </View>
      ) : null}
      {content.benefits.length ? (
        <>
          <Text style={styles.subHead}>{content.home.benefits_heading}</Text>
          {content.benefits.map((b, i) => (
            <PaRow key={i} card icon="check-circle" tone="green" title={b.title} subtitle={b.summary || 'Learn more'} onPress={() => Linking.openURL(websiteUrl(`/about#benefit-${i + 1}`))} />
          ))}
        </>
      ) : null}

      {/* Profile tab landing: Log out always ends the screen. */}
      <LogoutButton style={{ marginTop: 28 }} />
    </ScrollView>
  );
}

/** Lab status pill: Ready (results in), Processing, Requested, Cancelled. */
function LabPill({ status, hasResults }: { status: LabRequest['status']; hasResults: boolean }) {
  if (status === 'completed' && hasResults) return <PaBadge tone="go" label="Ready" />;
  if (status === 'cancelled') return <PaBadge tone="stop" label="Cancelled" />;
  if (status === 'requested') return <PaBadge tone="ink" label="Requested" />;
  return <PaBadge tone="wait" label={status === 'completed' ? 'Completed' : 'Processing'} />;
}

function headline(s: string) {
  return s.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());
}

function formatDate(iso?: string | null) {
  if (!iso) return '—';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return iso;
  return d.toLocaleDateString('en-ZA', { day: '2-digit', month: 'short' });
}

const styles = StyleSheet.create({
  portals: { flexDirection: 'row', gap: 10, marginTop: 12 },
  portal: { flex: 1, backgroundColor: pa.navy, borderRadius: 18, padding: 14 },
  portalK: { fontFamily: paFonts.bold, fontSize: 11, letterSpacing: 0.8, textTransform: 'uppercase', color: pa.beacon },
  portalT: { fontFamily: paFonts.bold, fontSize: 14, color: '#fff', marginTop: 4 },
  container: { flex: 1, backgroundColor: pa.paper },
  alertCard: { backgroundColor: pa.surface, borderWidth: 1, borderColor: pa.line, borderRadius: 16, padding: 16, marginTop: 8 },
  alertLabel: { fontFamily: paFonts.black, fontSize: 14, color: pa.ink, marginBottom: 10 },
  alertRow: { flexDirection: 'row', flexWrap: 'wrap', gap: 6 },
  hint: { fontFamily: paFonts.bold, fontSize: 12, color: pa.go, marginTop: -2, marginBottom: 4 },
  subHead: { fontFamily: paFonts.black, fontSize: 14, color: pa.ink, marginTop: 14, marginBottom: 10 },
  topicCard: { backgroundColor: pa.navy, borderRadius: 20, padding: 18, marginBottom: 8 },
  topicEyebrow: { fontFamily: paFonts.black, fontSize: 11, letterSpacing: 1.4, textTransform: 'uppercase', color: pa.beacon },
  topicTitle: { fontFamily: paFonts.black, fontSize: 18, color: '#fff', marginTop: 6 },
  topicBtn: { backgroundColor: pa.signal, borderRadius: 999, paddingHorizontal: 16, paddingVertical: 9 },
  topicBtnText: { fontFamily: paFonts.bold, fontSize: 13, color: '#fff' },
  topicGhost: { borderWidth: 1, borderColor: 'rgba(255,255,255,0.4)', borderRadius: 999, paddingHorizontal: 16, paddingVertical: 9 },
  topicGhostText: { fontFamily: paFonts.bold, fontSize: 13, color: '#fff' },
});
