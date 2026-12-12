import React, { useEffect, useState } from 'react';
import { Alert, Pressable, ScrollView, Text, View } from 'react-native';
import { Feather } from '@expo/vector-icons';
import { api } from '../../api/client';
import { pa } from '../../theme';
import { Btn, Card, Chips, Field, k, Loading, Section, WhenPicker, useAction, useLoad, ymd } from './kit';
import type { TodayData } from './TodayScreen';

type Target = { id: number; label: string; sub?: string | null };

const ID_FIELD: Record<string, string> = { customer: 'contact_id', lead: 'lead_id', provider: 'provider_application_id' };

/** Plan a visit for myself: who (customer, lead, provider, outreach venue), why and when. */
export default function PlanVisitScreen({ navigation, route }: any) {
  const pre = route.params ?? {};
  const { data } = useLoad<TodayData>('/staff/today');
  const { busy, run } = useAction();
  const [kind, setKind] = useState<string>(pre.kind ?? 'customer');
  const [q, setQ] = useState('');
  const [targets, setTargets] = useState<Target[] | null>(null);
  const [target, setTarget] = useState<Target | null>(pre.target ?? null);
  const [venue, setVenue] = useState('');
  const [purpose, setPurpose] = useState<string | null>(null);
  const [other, setOther] = useState('');
  const [whenAt, setWhenAt] = useState(() => {
    const n = new Date();
    const h = n.getHours() + 1;
    return h >= 18 ? `${ymd(new Date(n.getTime() + 86400000))} 09:00` : `${ymd(n)} ${String(Math.max(h, 8)).padStart(2, '0')}:00`;
  });

  useEffect(() => {
    if (kind === 'outreach') return;
    let live = true;
    const t = setTimeout(() => {
      setTargets(null);
      api.get<{ data: Target[] }>('/staff/visit-targets', { params: { kind, q } }).then(({ data: r }) => live && setTargets(r.data)).catch(() => live && setTargets([]));
    }, 300);
    return () => {
      live = false;
      clearTimeout(t);
    };
  }, [kind, q]);

  const purposes: string[] = data ? (Array.isArray(data.purposes) ? data.purposes : Object.values(data.purposes)) : [];

  async function save() {
    const why = purpose === '__other' ? other.trim() : purpose;
    if (kind === 'outreach' ? !venue.trim() : !target) return Alert.alert('Almost there', kind === 'outreach' ? 'Enter the venue name.' : 'Choose who you are visiting.');
    if (!why) return Alert.alert('Almost there', 'Choose the purpose of the visit.');
    const body: Record<string, unknown> = { kind, purpose: why, planned_at: whenAt };
    if (kind === 'outreach') body.venue_name = venue.trim();
    else body[ID_FIELD[kind]] = target!.id;
    const r = await run('save', () => api.post('/staff/visits', body), 'Visit planned');
    if (r) navigation.goBack();
  }

  if (!data) return <View style={{ flex: 1, backgroundColor: pa.paper }}><Loading /></View>;

  return (
    <ScrollView style={{ flex: 1, backgroundColor: pa.paper }} contentContainerStyle={{ padding: 16, paddingBottom: 40 }} keyboardShouldPersistTaps="handled">
      <Section title="Visiting">
        <Chips value={kind} options={Object.entries(data.kinds).map(([key, label]) => ({ key, label }))} onChange={(x) => { setKind(x); setTarget(null); setQ(''); }} />
      </Section>

      <Section title={kind === 'outreach' ? 'Venue' : 'Who'}>
        {kind === 'outreach' ? (
          <Field value={venue} onChangeText={setVenue} placeholder="e.g. Soweto community hall" />
        ) : target ? (
          <Card style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}>
            <Feather name="check-circle" size={18} color={pa.go} />
            <View style={{ flex: 1 }}>
              <Text style={k.strong}>{target.label}</Text>
              {target.sub ? <Text style={k.small}>{target.sub}</Text> : null}
            </View>
            <Text style={k.link} onPress={() => setTarget(null)}>Change</Text>
          </Card>
        ) : (
          <>
            <Field value={q} onChangeText={setQ} placeholder={kind === 'lead' ? 'Search leads (empty = my leads)' : 'Search by name'} autoCorrect={false} />
            <Card style={{ paddingVertical: 2 }}>
              {targets === null ? (
                <Loading />
              ) : targets.length ? (
                targets.map((t) => (
                  <Pressable key={t.id} onPress={() => setTarget(t)} style={({ pressed }) => [{ paddingVertical: 11, borderBottomWidth: 0.5, borderBottomColor: pa.line }, pressed && { opacity: 0.6 }]}>
                    <Text style={k.strong} numberOfLines={1}>{t.label}</Text>
                    {t.sub ? <Text style={k.small} numberOfLines={1}>{t.sub}</Text> : null}
                  </Pressable>
                ))
              ) : (
                <Text style={[k.muted, { paddingVertical: 14 }]}>Nothing found{q ? ` for “${q}”` : ''}.</Text>
              )}
            </Card>
          </>
        )}
      </Section>

      <Section title="Purpose">
        <Chips value={purpose} options={[...purposes.map((p) => ({ key: p, label: p })), { key: '__other', label: 'Other…' }]} onChange={setPurpose} />
        {purpose === '__other' ? <View style={{ marginTop: 10 }}><Field value={other} onChangeText={setOther} placeholder="Purpose" /></View> : null}
      </Section>

      <Section title="When">
        <WhenPicker value={whenAt} onChange={setWhenAt} />
      </Section>

      <Btn title="Plan visit" icon="calendar" onPress={save} busy={busy === 'save'} style={{ marginTop: 22 }} />
    </ScrollView>
  );
}
