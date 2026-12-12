import React, { useState } from 'react';
import { Alert, RefreshControl, ScrollView, StyleSheet, Text, View } from 'react-native';
import { api } from '../../api/client';
import { PaHero } from '../../components/pa';
import { pa, paFonts } from '../../theme';
import { Btn, Card, Chips, Empty, Field, k, Loading, Pill, Section, Segmented, Sheet, Stat, day, money, toneOf, useAction, useLoad } from '../sales/kit';

type Referral = { id: number; reference: string; company: string | null; name: string; state: string; color: string; created_at: string | null; earned: number };
type Home = {
  agent: { name: string; company: string | null; plan: string | null };
  totals: { month: number; unpaid: number; year: number };
  referrals: number; open: number; won: number; recent: Referral[];
  segments: Record<string, string>; provinces: Record<string, string>;
};
type Commission = { year: number; years: number[]; totals: Home['totals']; items: { id: number; date: string; customer: string | null; deal: string | null; base: number; rate: number; amount: number; status: string }[] };

/** Sales agent portal (/account/agent on the website): refer a business, track referrals and commission. */
export default function AgentScreen() {
  const [tab, setTab] = useState<'home' | 'referrals' | 'commission'>('home');
  const home = useLoad<Home>('/agent');
  const [refer, setRefer] = useState(false);

  return (
    <View style={{ flex: 1, backgroundColor: pa.paper }}>
      <Segmented style={{ margin: 16, marginBottom: 4 }} value={tab} onChange={setTab} options={[{ key: 'home', label: 'Overview' }, { key: 'referrals', label: 'Referrals' }, { key: 'commission', label: 'Commission' }]} />
      {tab === 'home' ? (
        <ScrollView contentContainerStyle={{ padding: 16, paddingBottom: 40 }} refreshControl={<RefreshControl refreshing={home.refreshing} onRefresh={() => home.reload(true)} tintColor={pa.signal} />}>
          {!home.data ? (
            <Loading error={home.error} onRetry={() => home.reload()} />
          ) : (
            <>
              <PaHero>
                <Text style={s.heroK}>Sales agent{home.data.agent.plan ? ` · ${home.data.agent.plan}` : ''}</Text>
                <Text style={s.heroName}>{home.data.agent.company || home.data.agent.name}</Text>
                <View style={{ flexDirection: 'row', gap: 8, marginTop: 14 }}>
                  <HeroStat label="Referrals" value={String(home.data.referrals)} />
                  <HeroStat label="In progress" value={String(home.data.open)} />
                  <HeroStat label="Signed up" value={String(home.data.won)} />
                </View>
              </PaHero>
              <Btn title="Refer a business" icon="user-plus" onPress={() => setRefer(true)} style={{ marginTop: 14 }} />
              <View style={{ flexDirection: 'row', gap: 8, marginTop: 14 }}>
                <Stat label="This month" value={money(home.data.totals.month)} />
                <Stat label="To be paid" value={money(home.data.totals.unpaid)} tone="wait" />
                <Stat label="Paid this year" value={money(home.data.totals.year)} tone="go" />
              </View>
              <Section title="Latest referrals">
                {home.data.recent.length ? home.data.recent.map((r) => <ReferralCard key={r.id} r={r} />) : <Empty icon="users" text="No referrals yet. Refer your first business above." />}
              </Section>
            </>
          )}
        </ScrollView>
      ) : tab === 'referrals' ? (
        <Referrals />
      ) : (
        <CommissionList />
      )}
      {refer && home.data ? <ReferSheet segments={home.data.segments} provinces={home.data.provinces} onClose={() => setRefer(false)} onDone={() => { setRefer(false); home.reload(); }} /> : null}
    </View>
  );
}

function HeroStat({ label, value }: { label: string; value: string }) {
  return (
    <View style={s.heroStat}>
      <Text style={s.heroStatV}>{value}</Text>
      <Text style={s.heroStatK}>{label}</Text>
    </View>
  );
}

function ReferralCard({ r }: { r: Referral }) {
  return (
    <Card style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}>
      <View style={{ flex: 1 }}>
        <Text style={k.strong} numberOfLines={1}>{r.company || r.name}</Text>
        <Text style={k.small}>{r.reference} · {day(r.created_at)}{r.earned ? ` · earned ${money(r.earned, 2)}` : ''}</Text>
      </View>
      <Pill text={r.state} tone={toneOf(r.color)} />
    </Card>
  );
}

function Referrals() {
  const { data, error, refreshing, reload } = useLoad<{ data: Referral[] }>('/agent/referrals');
  return (
    <ScrollView contentContainerStyle={{ padding: 16, paddingBottom: 40 }} refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => reload(true)} tintColor={pa.signal} />}>
      {!data ? <Loading error={error} onRetry={() => reload()} /> : data.data.length ? data.data.map((r) => <ReferralCard key={r.id} r={r} />) : <Empty icon="users" text="No referrals yet." />}
    </ScrollView>
  );
}

function CommissionList() {
  const [year, setYear] = useState<number | null>(null);
  const { data, error, refreshing, reload } = useLoad<Commission>('/agent/commission', year ? { year } : undefined);
  return (
    <ScrollView contentContainerStyle={{ padding: 16, paddingBottom: 40 }} refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => reload(true)} tintColor={pa.signal} />}>
      {!data ? (
        <Loading error={error} onRetry={() => reload()} />
      ) : (
        <>
          {data.years.length > 1 ? <Chips wrap={false} value={data.year} options={data.years.map((y) => ({ key: y, label: String(y) }))} onChange={setYear} /> : null}
          <View style={{ height: 10 }} />
          {data.items.length ? (
            <Card style={{ paddingVertical: 4 }}>
              {data.items.map((c, i) => (
                <View key={c.id} style={[s.line, i === data.items.length - 1 && { borderBottomWidth: 0 }]}>
                  <View style={{ flex: 1 }}>
                    <Text style={k.strong} numberOfLines={1}>{c.customer ?? c.deal ?? 'Commission'}</Text>
                    <Text style={k.small}>{c.date} · {c.rate}% of {money(c.base, 2)} · {c.status}</Text>
                  </View>
                  <Text style={[k.strong, { fontVariant: ['tabular-nums'] }]}>{money(c.amount, 2)}</Text>
                </View>
              ))}
            </Card>
          ) : (
            <Empty icon="dollar-sign" text={`No commission in ${data.year}.`} />
          )}
        </>
      )}
    </ScrollView>
  );
}

function ReferSheet({ segments, provinces, onClose, onDone }: { segments: Record<string, string>; provinces: Record<string, string>; onClose: () => void; onDone: () => void }) {
  const { busy, run } = useAction();
  const [f, setF] = useState({ company: '', name: '', title: '', email: '', phone: '', city: '', notes: '' });
  const [segment, setSegment] = useState<string | null>(null);
  const [province, setProvince] = useState<string | null>(null);
  const [consent, setConsent] = useState(false);
  const set = (key: keyof typeof f) => (v: string) => setF((x) => ({ ...x, [key]: v }));

  async function save() {
    if (!f.company.trim() || !f.name.trim()) return Alert.alert('Almost there', 'Enter the business name and the contact person.');
    if (!f.email.trim() && !f.phone.trim()) return Alert.alert('Almost there', 'Enter an email address or a phone number.');
    if (!consent) return Alert.alert('Consent needed', 'Please confirm the business agreed that Prompt Aid may contact them.');
    const body = { ...Object.fromEntries(Object.entries(f).map(([key, v]) => [key, v.trim() || undefined])), segment: segment ?? undefined, province: province ?? undefined, consent: true };
    const r = await run('refer', () => api.post('/agent/referrals', body), 'Referral sent');
    if (r) onDone();
  }

  return (
    <Sheet visible title="Refer a business" onClose={onClose} footer={<Btn title="Send referral" onPress={save} busy={busy === 'refer'} />}>
      <Field label="Business name" value={f.company} onChangeText={set('company')} />
      <Text style={k.label}>Type of business</Text>
      <Chips value={segment} options={Object.entries(segments).map(([key, label]) => ({ key, label }))} onChange={(x) => setSegment(x === segment ? null : x)} />
      <View style={{ height: 12 }} />
      <Field label="Contact person" value={f.name} onChangeText={set('name')} />
      <Field label="Their job title (optional)" value={f.title} onChangeText={set('title')} />
      <Field label="Phone" keyboardType="phone-pad" value={f.phone} onChangeText={set('phone')} />
      <Field label="Email" keyboardType="email-address" autoCapitalize="none" value={f.email} onChangeText={set('email')} />
      <Field label="Town / city" value={f.city} onChangeText={set('city')} />
      <Chips value={province} options={Object.entries(provinces).map(([key, label]) => ({ key, label }))} onChange={(x) => setProvince(x === province ? null : x)} />
      <View style={{ height: 12 }} />
      <Field label="Anything we should know (optional)" value={f.notes} onChangeText={set('notes')} multiline />
      <Chips value={consent ? 'y' : 'n'} options={[{ key: 'y', label: '✓ They agreed Prompt Aid may contact them' }, { key: 'n', label: 'Not yet' }]} onChange={(x) => setConsent(x === 'y')} />
    </Sheet>
  );
}

const s = StyleSheet.create({
  heroK: { fontFamily: paFonts.bold, fontSize: 11, letterSpacing: 1, textTransform: 'uppercase', color: 'rgba(255,255,255,0.7)' },
  heroName: { fontFamily: paFonts.black, fontSize: 22, color: '#fff', marginTop: 4 },
  heroStat: { flex: 1, backgroundColor: 'rgba(255,255,255,0.08)', borderRadius: 12, padding: 10 },
  heroStatV: { fontFamily: paFonts.black, fontSize: 20, color: '#fff' },
  heroStatK: { fontFamily: paFonts.medium, fontSize: 11, color: 'rgba(255,255,255,0.7)' },
  line: { flexDirection: 'row', alignItems: 'center', gap: 10, paddingVertical: 10, borderBottomWidth: StyleSheet.hairlineWidth, borderBottomColor: pa.line },
});
