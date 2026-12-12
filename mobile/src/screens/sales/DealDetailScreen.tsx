import React, { useLayoutEffect, useState } from 'react';
import { Alert, RefreshControl, ScrollView, StyleSheet, Text, View } from 'react-native';
import { api } from '../../api/client';
import { pa, paFonts } from '../../theme';
import { Btn, Card, Chips, Empty, k, Loading, Pill, Section, Sheet, Stat, ago, money, useAction, useLoad } from './kit';
import { Deal } from './LeadsScreen';
import { LogSheet, LostSheet } from './LeadDetailScreen';

type Detail = {
  deal: Deal & { description: string | null; can_edit: boolean };
  activities: { id: number; kind_label: string; summary: string; body: string | null; at: string | null; by: string | null }[];
  stages: { id: number; name: string; is_won: boolean }[];
};

const KINDS = { call: 'Call', meeting: 'Meeting', email: 'Email', note: 'Note' };
const LOST = ['Chose a competitor', 'Too expensive', 'No budget now', 'Not the right fit', 'No decision / went quiet', 'Timing: maybe later'];

/** One deal: amount, stage (move / won / lost for the owner or a manager), timeline. */
export default function DealDetailScreen({ navigation, route }: any) {
  const id: number = route.params.id;
  const { data, error, refreshing, reload } = useLoad<Detail>(`/staff/deals/${id}`);
  const { busy, run } = useAction();
  const [sheet, setSheet] = useState<null | 'move' | 'log' | 'lost'>(null);
  const [to, setTo] = useState<number | null>(null);

  useLayoutEffect(() => {
    if (data) navigation.setOptions({ title: data.deal.number });
  }, [data, navigation]);

  if (!data) return <View style={{ flex: 1, backgroundColor: pa.paper }}><Loading error={error} onRetry={() => reload()} /></View>;
  const d = data.deal;
  const open = d.status === 'open';

  async function move() {
    if (!to || to === d.stage?.id) return setSheet(null);
    const r = await run('move', () => api.post(`/staff/deals/${id}/move`, { stage_id: to }), 'Deal');
    if (r) {
      setSheet(null);
      reload();
    }
  }

  function won() {
    Alert.alert('Mark this deal as won?', `${d.name} · ${money(d.amount)}`, [
      { text: 'Not yet', style: 'cancel' },
      {
        text: 'Won',
        onPress: async () => {
          const r = await run('won', () => api.post(`/staff/deals/${id}/won`, {}), 'Deal');
          if (r) reload();
        },
      },
    ]);
  }

  return (
    <ScrollView
      style={{ flex: 1, backgroundColor: pa.paper }}
      contentContainerStyle={{ padding: 16, paddingBottom: 40 }}
      refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => reload(true)} tintColor={pa.signal} />}
    >
      <Card>
        <Text style={s.name}>{d.name}</Text>
        <Text style={k.muted}>{[d.customer, d.type, d.owner ? 'Owner: ' + d.owner : null].filter(Boolean).join(' · ')}</Text>
        <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 6, marginTop: 10 }}>
          <Pill text={open ? d.stage?.name ?? 'Open' : d.status_label} tone={d.status === 'won' ? 'go' : d.status === 'lost' ? 'stop' : 'info'} color={d.stage?.color} />
          {d.overdue ? <Pill text="Close date passed" tone="stop" /> : null}
          {d.approval ? <Pill text={d.approval} tone="wait" /> : null}
        </View>
        {d.next_step ? <Text style={[k.body, { marginTop: 10 }]}>Next: {d.next_step}</Text> : null}
        {d.lost_reason ? <Text style={[k.small, { marginTop: 8, color: pa.signalInk }]}>Lost: {d.lost_reason}</Text> : null}
      </Card>

      <View style={{ flexDirection: 'row', gap: 8, marginBottom: 10 }}>
        <Stat label="Amount" value={money(d.amount)} />
        <Stat label="Chance" value={`${d.probability}%`} sub={`Weighted ${money(d.weighted)}`} />
        <Stat label="Close" value={d.close_date ?? '—'} tone={d.overdue ? 'stop' : undefined} />
      </View>

      <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
        <Btn small title="Log activity" icon="plus" onPress={() => setSheet('log')} />
        {open && d.can_edit ? <Btn small title="Move stage" icon="arrow-right" tone="ghost" onPress={() => { setTo(d.stage?.id ?? null); setSheet('move'); }} /> : null}
        {open && d.can_edit ? <Btn small title="Won" icon="award" tone="go" onPress={won} busy={busy === 'won'} /> : null}
        {open && d.can_edit ? <Btn small title="Lost" tone="danger" onPress={() => setSheet('lost')} /> : null}
        {d.lead_id ? <Btn small title="Open lead" icon="user" tone="ghost" onPress={() => navigation.push('LeadDetail', { id: d.lead_id })} /> : null}
      </View>
      {open && !d.can_edit ? <Text style={[k.small, { marginTop: 8 }]}>Only the deal owner or a sales manager can move this deal.</Text> : null}

      {d.description ? (
        <Section title="About">
          <Card><Text style={k.body}>{d.description}</Text></Card>
        </Section>
      ) : null}

      <Section title="Timeline">
        {data.activities.length ? (
          <Card style={{ paddingVertical: 6 }}>
            {data.activities.map((a, i) => (
              <View key={a.id} style={[s.act, i === data.activities.length - 1 && { borderBottomWidth: 0 }]}>
                <Text style={s.actTitle}>{a.summary}</Text>
                {a.body ? <Text style={k.body}>{a.body}</Text> : null}
                <Text style={k.small}>{a.kind_label} · {ago(a.at)}{a.by ? ' · ' + a.by : ''}</Text>
              </View>
            ))}
          </Card>
        ) : (
          <Empty icon="clock" text="Nothing logged on this deal yet." />
        )}
      </Section>

      <Sheet visible={sheet === 'move'} title="Move to stage" onClose={() => setSheet(null)} footer={<Btn title="Move" onPress={move} busy={busy === 'move'} />}>
        <Chips value={to} options={data.stages.map((x) => ({ key: x.id, label: x.is_won ? `${x.name} 🎉` : x.name }))} onChange={setTo} />
      </Sheet>
      {sheet === 'log' ? <LogSheet path={`/staff/deals/${id}/activity`} meta={{ activity_kinds: KINDS, activity_outcomes: {} }} outcomes={false} onClose={() => setSheet(null)} onDone={() => { setSheet(null); reload(); }} /> : null}
      {sheet === 'lost' ? <LostSheet path={`/staff/deals/${id}/lost`} reasons={LOST} onClose={() => setSheet(null)} onDone={() => { setSheet(null); reload(); }} /> : null}
    </ScrollView>
  );
}

const s = StyleSheet.create({
  name: { fontFamily: paFonts.black, fontSize: 21, color: pa.ink, letterSpacing: -0.3 },
  act: { paddingVertical: 10, borderBottomWidth: StyleSheet.hairlineWidth, borderBottomColor: pa.line, gap: 2 },
  actTitle: { fontFamily: paFonts.semibold, fontSize: 14, color: pa.ink },
});
