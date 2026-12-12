import React, { useLayoutEffect, useState } from 'react';
import { Alert, Linking, RefreshControl, ScrollView, StyleSheet, Text, View } from 'react-native';
import { Feather } from '@expo/vector-icons';
import { api } from '../../api/client';
import { pa, paFonts } from '../../theme';
import { Btn, Card, Chips, Empty, Field, k, Loading, Pill, Row, Section, Sheet, WhenPicker, ago, money, useAction, useLoad, when, ymd } from './kit';
import { DealCard, Deal, LeadRow } from './LeadsScreen';

type Activity = { id: number; kind: string; kind_label: string; summary: string; body: string | null; outcome: string | null; at: string | null; by: string | null };
type Detail = {
  lead: LeadRow & { description: string | null };
  activities: Activity[];
  reminders: { id: number; at: string; note: string; mine: boolean }[];
  visits: { id: number; at: string; status: string; purpose: string | null; by: string | null; outcome: string | null }[];
  deals: Deal[];
  can_manage: boolean;
};
type Meta = {
  can_manage: boolean; statuses: { id: number; name: string; color: string | null }[];
  activity_kinds: Record<string, string>; activity_outcomes: Record<string, string>; lost_reasons: Record<string, string> | string[];
};

const KIND_ICON: Record<string, keyof typeof Feather.glyphMap> = { call: 'phone', meeting: 'users', email: 'mail', note: 'edit-3', visit: 'map-pin', system: 'info' };

/** One lead: contact buttons, status, timeline, reminders, visits and deals. */
export default function LeadDetailScreen({ navigation, route }: any) {
  const id: number = route.params.id;
  const { data, error, refreshing, reload } = useLoad<Detail>(`/staff/leads/${id}`);
  const { data: meta } = useLoad<Meta>('/staff/leads/meta');
  const { busy, run } = useAction();
  const [sheet, setSheet] = useState<null | 'log' | 'remind' | 'move' | 'lost'>(null);

  useLayoutEffect(() => {
    if (data) navigation.setOptions({ title: data.lead.reference });
  }, [data, navigation]);

  if (!data) return <View style={{ flex: 1, backgroundColor: pa.paper }}><Loading error={error} onRetry={() => reload()} /></View>;
  const l = data.lead;

  async function reopen() {
    const r = await run('reopen', () => api.post(`/staff/leads/${id}/reopen`, {}), 'Lead');
    if (r) reload();
  }

  async function reminderDone(rid: number) {
    const r = await run('rd' + rid, () => api.post(`/staff/reminders/${rid}/done`, {}));
    if (r) reload();
  }

  return (
    <ScrollView
      style={{ flex: 1, backgroundColor: pa.paper }}
      contentContainerStyle={{ padding: 16, paddingBottom: 40 }}
      refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => reload(true)} tintColor={pa.signal} />}
    >
      <Card>
        <Text style={s.name}>{l.label}</Text>
        <Text style={k.muted}>
          {[l.company && l.name !== l.label ? l.name : null, l.title, l.city, l.province].filter(Boolean).join(' · ') || l.reference}
        </Text>
        <View style={s.pills}>
          {l.open ? <Pill text={l.status?.name ?? l.state} tone="info" color={l.status?.color} /> : <Pill text={l.state} tone={l.lost_reason ? 'stop' : 'go'} />}
          {l.segment_label ? <Pill text={l.segment_label} /> : null}
          {l.value ? <Pill text={money(l.value)} tone="ink" /> : null}
        </View>
        {l.lost_reason ? <Text style={[k.small, { marginTop: 8, color: pa.signalInk }]}>Lost: {l.lost_reason}</Text> : null}
        <View style={s.contact}>
          {l.phone ? <Btn small title="Call" icon="phone" tone="go" onPress={() => Linking.openURL(`tel:${l.phone}`)} /> : null}
          {l.phone ? <Btn small title="WhatsApp" icon="message-circle" tone="ghost" onPress={() => Linking.openURL(`https://wa.me/${(l.phone ?? '').replace(/\D/g, '').replace(/^0/, '27')}`)} /> : null}
          {l.email ? <Btn small title="Email" icon="mail" tone="ghost" onPress={() => Linking.openURL(`mailto:${l.email}`)} /> : null}
        </View>
        <Text style={[k.small, { marginTop: 10 }]}>
          {l.assignee ? `Owner: ${l.assignee.name}` : 'Unassigned'}{l.department ? ` · ${l.department}` : ''}{l.source ? ` · Source: ${l.source}` : ''}
        </Text>
      </Card>

      <View style={s.actions}>
        <Btn small title="Log call / meeting" icon="plus" onPress={() => setSheet('log')} />
        <Btn small title="Reminder" icon="bell" tone="ghost" onPress={() => setSheet('remind')} />
        {l.open ? <Btn small title="Plan visit" icon="map-pin" tone="ghost" onPress={() => navigation.navigate('PlanVisit', { kind: 'lead', target: { id: l.id, label: l.label, sub: l.reference } })} /> : null}
        {data.can_manage && l.open ? <Btn small title="Move status" icon="arrow-right" tone="ghost" onPress={() => setSheet('move')} /> : null}
        {data.can_manage && l.open ? <Btn small title="Edit" icon="edit-2" tone="ghost" onPress={() => navigation.navigate('LeadForm', { lead: l })} /> : null}
        {data.can_manage && l.open ? <Btn small title="Mark lost" tone="danger" onPress={() => setSheet('lost')} /> : null}
        {data.can_manage && !l.open && l.lost_reason ? <Btn small title="Reopen" icon="rotate-ccw" tone="ghost" onPress={reopen} busy={busy === 'reopen'} /> : null}
      </View>

      {l.description ? (
        <Section title="About">
          <Card><Text style={k.body}>{l.description}</Text></Card>
        </Section>
      ) : null}

      {data.reminders.length ? (
        <Section title="Reminders">
          <Card style={{ paddingVertical: 2 }}>
            {data.reminders.map((r) => (
              <Row key={r.id} icon="bell" title={r.note} sub={when(r.at)} right={r.mine ? <Text style={k.link} onPress={() => reminderDone(r.id)}>Done</Text> : undefined} />
            ))}
          </Card>
        </Section>
      ) : null}

      {data.deals.length ? (
        <Section title="Deals">
          {data.deals.map((d) => <DealCard key={d.id} d={d} onPress={() => navigation.navigate('DealDetail', { id: d.id })} />)}
        </Section>
      ) : null}

      {data.visits.length ? (
        <Section title="Visits">
          <Card style={{ paddingVertical: 2 }}>
            {data.visits.map((v) => (
              <Row key={v.id} icon="map-pin" title={`${v.status}${v.purpose ? ' · ' + v.purpose : ''}`} sub={`${when(v.at)}${v.by ? ' · ' + v.by : ''}${v.outcome ? ' · ' + v.outcome : ''}`} />
            ))}
          </Card>
        </Section>
      ) : null}

      <Section title="Timeline">
        {data.activities.length ? (
          <View style={s.timeline}>
            {data.activities.map((a) => (
              <View key={a.id} style={s.tItem}>
                <View style={s.tIcon}><Feather name={KIND_ICON[a.kind] ?? 'circle'} size={13} color={pa.navy} /></View>
                <View style={{ flex: 1 }}>
                  <Text style={s.tTitle}>{a.summary}</Text>
                  {a.body ? <Text style={k.body}>{a.body}</Text> : null}
                  <Text style={k.small}>{a.kind_label}{a.outcome ? ' · ' + a.outcome : ''} · {ago(a.at)}{a.by ? ' · ' + a.by : ''}</Text>
                </View>
              </View>
            ))}
          </View>
        ) : (
          <Empty icon="clock" text="Nothing logged yet. Log your first call or meeting." />
        )}
      </Section>

      {sheet === 'log' && meta ? <LogSheet path={`/staff/leads/${id}/activity`} meta={meta} onClose={() => setSheet(null)} onDone={() => { setSheet(null); reload(); }} /> : null}
      {sheet === 'remind' ? <RemindSheet id={id} onClose={() => setSheet(null)} onDone={() => { setSheet(null); reload(); }} /> : null}
      {sheet === 'move' && meta ? <MoveSheet id={id} current={l.status?.id ?? null} meta={meta} onClose={() => setSheet(null)} onDone={() => { setSheet(null); reload(); }} /> : null}
      {sheet === 'lost' && meta ? <LostSheet path={`/staff/leads/${id}/lost`} reasons={meta.lost_reasons} onClose={() => setSheet(null)} onDone={() => { setSheet(null); reload(); }} /> : null}
    </ScrollView>
  );
}

export function LogSheet({ path, meta, onClose, onDone, outcomes = true }: { path: string; meta: Pick<Meta, 'activity_kinds' | 'activity_outcomes'>; onClose: () => void; onDone: () => void; outcomes?: boolean }) {
  const { busy, run } = useAction();
  const kinds = Object.entries(meta.activity_kinds).filter(([key]) => ['call', 'meeting', 'email', 'note'].includes(key)).map(([key, label]) => ({ key, label }));
  const [kind, setKind] = useState<string>('call');
  const [summary, setSummary] = useState('');
  const [body, setBody] = useState('');
  const [outcome, setOutcome] = useState<string | null>(null);
  const [follow, setFollow] = useState(false);
  const [followAt, setFollowAt] = useState(() => `${ymd(new Date(Date.now() + 2 * 86400000))} 09:00`);

  async function save() {
    if (!summary.trim()) return Alert.alert('Almost there', 'Add a short summary.');
    const r = await run('log', () =>
      api.post(path, { kind, summary: summary.trim(), body: body.trim() || undefined, outcome: outcomes ? outcome ?? undefined : undefined, follow_up_at: follow ? followAt : undefined }),
    );
    if (r) onDone();
  }

  return (
    <Sheet visible title="Log activity" onClose={onClose} footer={<Btn title="Add to timeline" onPress={save} busy={busy === 'log'} />}>
      <Chips value={kind} options={kinds} onChange={setKind} />
      <View style={{ height: 12 }} />
      <Field label="Summary" value={summary} onChangeText={setSummary} placeholder="e.g. Spoke to the practice manager" />
      <Field label="Details (optional)" value={body} onChangeText={setBody} multiline />
      {outcomes && Object.keys(meta.activity_outcomes ?? {}).length ? (
        <>
          <Text style={k.label}>Outcome</Text>
          <Chips value={outcome} options={Object.entries(meta.activity_outcomes).map(([key, label]) => ({ key, label }))} onChange={(x) => setOutcome(x === outcome ? null : x)} />
          <View style={{ height: 12 }} />
        </>
      ) : null}
      <Chips value={follow ? 'y' : 'n'} options={[{ key: 'n', label: 'No follow-up' }, { key: 'y', label: 'Remind me to follow up' }]} onChange={(x) => setFollow(x === 'y')} />
      {follow ? <View style={{ marginTop: 10 }}><WhenPicker value={followAt} onChange={setFollowAt} days={30} /></View> : null}
    </Sheet>
  );
}

function RemindSheet({ id, onClose, onDone }: { id: number; onClose: () => void; onDone: () => void }) {
  const { busy, run } = useAction();
  const [note, setNote] = useState('');
  const [at, setAt] = useState(() => `${ymd(new Date(Date.now() + 86400000))} 09:00`);
  async function save() {
    if (!note.trim()) return Alert.alert('Almost there', 'What should we remind you about?');
    const r = await run('rem', () => api.post(`/staff/leads/${id}/reminder`, { remind_at: at, note: note.trim() }), 'Reminder');
    if (r) onDone();
  }
  return (
    <Sheet visible title="Set a reminder" onClose={onClose} footer={<Btn title="Set reminder" onPress={save} busy={busy === 'rem'} />}>
      <Field label="Remind me to…" value={note} onChangeText={setNote} placeholder="e.g. Call back about pricing" />
      <WhenPicker value={at} onChange={setAt} days={30} />
    </Sheet>
  );
}

function MoveSheet({ id, current, meta, onClose, onDone }: { id: number; current: number | null; meta: Meta; onClose: () => void; onDone: () => void }) {
  const { busy, run } = useAction();
  const [to, setTo] = useState<number | null>(current);
  async function save() {
    if (!to || to === current) return onClose();
    const r = await run('move', () => api.post(`/staff/leads/${id}/move`, { status_id: to }));
    if (r) onDone();
  }
  return (
    <Sheet visible title="Move status" onClose={onClose} footer={<Btn title="Move" onPress={save} busy={busy === 'move'} />}>
      <Chips value={to} options={meta.statuses.map((x) => ({ key: x.id, label: x.name }))} onChange={setTo} />
    </Sheet>
  );
}

export function LostSheet({ path, reasons, onClose, onDone }: { path: string; reasons: Record<string, string> | string[]; onClose: () => void; onDone: () => void }) {
  const { busy, run } = useAction();
  const list = Array.isArray(reasons) ? reasons : Object.values(reasons);
  const [reason, setReason] = useState<string | null>(null);
  const [other, setOther] = useState('');
  async function save() {
    const why = reason === '__other' ? other.trim() : reason;
    if (!why) return Alert.alert('Almost there', 'Pick a reason.');
    const r = await run('lost', () => api.post(path, { reason: why }));
    if (r) onDone();
  }
  return (
    <Sheet visible title="Mark as lost" onClose={onClose} footer={<Btn title="Mark as lost" tone="danger" onPress={save} busy={busy === 'lost'} />}>
      <Chips value={reason} options={[...list.map((x) => ({ key: x, label: x })), { key: '__other', label: 'Other…' }]} onChange={setReason} />
      {reason === '__other' ? <View style={{ marginTop: 10 }}><Field value={other} onChangeText={setOther} placeholder="Reason" /></View> : null}
    </Sheet>
  );
}

const s = StyleSheet.create({
  name: { fontFamily: paFonts.black, fontSize: 22, color: pa.ink, letterSpacing: -0.3 },
  pills: { flexDirection: 'row', flexWrap: 'wrap', gap: 6, marginTop: 10 },
  contact: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginTop: 14 },
  actions: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginBottom: 4 },
  timeline: { borderLeftWidth: 2, borderLeftColor: pa.line, marginLeft: 12, paddingLeft: 0 },
  tItem: { flexDirection: 'row', gap: 12, marginBottom: 14, marginLeft: -13 },
  tIcon: { width: 24, height: 24, borderRadius: 12, backgroundColor: pa.infoWash, borderWidth: 2, borderColor: pa.paper, alignItems: 'center', justifyContent: 'center' },
  tTitle: { fontFamily: paFonts.semibold, fontSize: 14, color: pa.ink },
});
