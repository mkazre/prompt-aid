import React, { useState } from 'react';
import { Alert, RefreshControl, ScrollView, StyleSheet, Text, View } from 'react-native';
import { api } from '../../api/client';
import { pa, paFonts } from '../../theme';
import { Btn, Card, Chips, Empty, Field, k, Loading, Pill, Row, Section, Segmented, Sheet, Stat, WhenPicker, money, openSigned, useAction, useLoad, ymd } from './kit';

type Leave = { id: number; type: string; start: string; end: string; period: string; days: number; half_day: boolean; reason: string | null; status: string; status_label: string; note: string | null; can_cancel: boolean };
type Claim = {
  id: number; reference: string; title: string; status: string; status_label: string; total: number; submitted_at: string | null; note: string | null; can_submit: boolean;
  lines: { date: string; category: string; description: string | null; amount: number; km: number | null; has_slip: boolean }[];
};
export type ESS = {
  employee: { name: string; number: string | null; job_title: string | null };
  payslips: { id: number; label: string; pay_date: string; gross: number; net: number }[];
  leave: { balances: { id: number; name: string; tracks: boolean; available: number | null; pending: number; taken: number; half_days: boolean }[]; requests: Leave[]; types: { id: number; name: string; allow_half_days: boolean }[] };
  claims: Claim[];
  claim_categories: Record<string, string>;
  mileage_rate: number;
  receipt_required_over: number;
};

const tone = (st: string) => (['approved', 'paid', 'finalised'].includes(st) ? 'go' : ['declined', 'rejected', 'cancelled'].includes(st) ? 'stop' : st === 'draft' ? 'muted' : 'wait');

/** Payslips, leave and expense claims for Prompt Aid's own staff (Staff → Self-service on the website). */
export default function SelfServiceScreen({ navigation, route }: any) {
  const [tab, setTab] = useState<'pay' | 'leave' | 'claims'>(route.params?.tab ?? 'pay');
  const { data, error, refreshing, reload } = useLoad<ESS>('/staff/self-service');
  const { busy, run } = useAction();
  const [leaveOpen, setLeaveOpen] = useState(false);

  async function cancelLeave(l: Leave) {
    Alert.alert('Cancel this leave?', `${l.type} · ${l.period}`, [
      { text: 'Keep it', style: 'cancel' },
      { text: 'Cancel leave', style: 'destructive', onPress: async () => { const r = await run('cl' + l.id, () => api.post(`/staff/leave/${l.id}/cancel`, {}), 'Leave'); if (r) reload(); } },
    ]);
  }

  async function submitClaim(c: Claim) {
    const r = await run('sc' + c.id, () => api.post(`/staff/claims/${c.id}/submit`, {}), 'Expense claim');
    if (r) reload();
  }

  return (
    <View style={{ flex: 1, backgroundColor: pa.paper }}>
      <Segmented style={{ margin: 16, marginBottom: 4 }} value={tab} onChange={setTab} options={[{ key: 'pay', label: 'Payslips' }, { key: 'leave', label: 'Leave' }, { key: 'claims', label: 'Claims' }]} />
      <ScrollView contentContainerStyle={{ padding: 16, paddingBottom: 40 }} refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => reload(true)} tintColor={pa.signal} />}>
        {!data ? (
          <Loading error={error} onRetry={() => reload()} />
        ) : tab === 'pay' ? (
          data.payslips.length ? (
            <Card style={{ paddingVertical: 2 }}>
              {data.payslips.map((p) => (
                <Row
                  key={p.id}
                  icon="file-text"
                  title={p.label}
                  sub={`Paid ${p.pay_date} · gross ${money(p.gross, 2)}`}
                  right={<Text style={s.amount}>{money(p.net, 2)}</Text>}
                  onPress={() => openSigned(`/staff/payslips/${p.id}/link`)}
                />
              ))}
            </Card>
          ) : (
            <Empty icon="file-text" text="No payslips yet. They appear here once payroll is finalised." />
          )
        ) : tab === 'leave' ? (
          <>
            <View style={s.balances}>
              {data.leave.balances.filter((b) => b.tracks).slice(0, 4).map((b) => (
                <Stat key={b.id} label={b.name} value={`${b.available ?? 0} d`} sub={b.pending ? `${b.pending} pending` : `${b.taken} taken`} />
              ))}
            </View>
            <Btn title="Request leave" icon="plus" onPress={() => setLeaveOpen(true)} style={{ marginTop: 6 }} />
            <Section title="My requests">
              {data.leave.requests.length ? (
                data.leave.requests.map((l) => (
                  <Card key={l.id}>
                    <View style={{ flexDirection: 'row', gap: 8 }}>
                      <View style={{ flex: 1 }}>
                        <Text style={k.strong}>{l.type}</Text>
                        <Text style={k.small}>{l.period} · {l.days} day{l.days === 1 ? '' : 's'}</Text>
                      </View>
                      <Pill text={l.status_label} tone={tone(l.status)} />
                    </View>
                    {l.reason ? <Text style={[k.body, { marginTop: 6 }]}>{l.reason}</Text> : null}
                    {l.note ? <Text style={[k.small, { marginTop: 6 }]}>Manager: {l.note}</Text> : null}
                    {l.can_cancel ? <Text style={[k.link, { marginTop: 10 }]} onPress={() => cancelLeave(l)}>{busy === 'cl' + l.id ? 'Cancelling…' : 'Cancel request'}</Text> : null}
                  </Card>
                ))
              ) : (
                <Empty icon="sun" text="No leave requests yet." />
              )}
            </Section>
          </>
        ) : (
          <>
            <Btn title="New expense claim" icon="plus" onPress={() => navigation.navigate('ClaimForm', { categories: data.claim_categories, mileage_rate: data.mileage_rate, receipt_over: data.receipt_required_over })} />
            <Section title="My claims">
              {data.claims.length ? (
                data.claims.map((c) => (
                  <Card key={c.id}>
                    <View style={{ flexDirection: 'row', gap: 8 }}>
                      <View style={{ flex: 1 }}>
                        <Text style={k.strong} numberOfLines={1}>{c.title}</Text>
                        <Text style={k.small}>{c.reference} · {c.lines.length} line{c.lines.length === 1 ? '' : 's'}</Text>
                      </View>
                      <View style={{ alignItems: 'flex-end', gap: 4 }}>
                        <Text style={s.amount}>{money(c.total, 2)}</Text>
                        <Pill text={c.status_label} tone={tone(c.status)} />
                      </View>
                    </View>
                    {c.lines.slice(0, 4).map((l, i) => (
                      <Text key={i} style={[k.small, { marginTop: i ? 2 : 8 }]} numberOfLines={1}>
                        {l.date} · {l.category}{l.km ? ` · ${l.km} km` : ''}{l.description ? ` · ${l.description}` : ''} · {money(l.amount, 2)}{l.has_slip ? ' 📎' : ''}
                      </Text>
                    ))}
                    {c.note ? <Text style={[k.small, { marginTop: 6, color: c.status === 'declined' ? pa.signalInk : pa.muted }]}>Note: {c.note}</Text> : null}
                    {c.can_submit ? <Btn small title="Submit for approval" icon="send" onPress={() => submitClaim(c)} busy={busy === 'sc' + c.id} style={{ marginTop: 10, alignSelf: 'flex-start' }} /> : null}
                  </Card>
                ))
              ) : (
                <Empty icon="credit-card" text="No expense claims yet." />
              )}
            </Section>
          </>
        )}
      </ScrollView>
      {leaveOpen && data ? <LeaveSheet types={data.leave.types} onClose={() => setLeaveOpen(false)} onDone={() => { setLeaveOpen(false); reload(); }} /> : null}
    </View>
  );
}

function LeaveSheet({ types, onClose, onDone }: { types: ESS['leave']['types']; onClose: () => void; onDone: () => void }) {
  const { busy, run } = useAction();
  const [type, setType] = useState<number | null>(types[0]?.id ?? null);
  const [start, setStart] = useState(ymd(new Date(Date.now() + 86400000)));
  const [end, setEnd] = useState(ymd(new Date(Date.now() + 86400000)));
  const [half, setHalf] = useState(false);
  const [reason, setReason] = useState('');
  const t = types.find((x) => x.id === type);

  async function save() {
    if (!type) return;
    if (end < start) return Alert.alert('Check the dates', 'The last day cannot be before the first day.');
    const r = await run('leave', () => api.post('/staff/leave', { leave_type_id: type, start_date: start, end_date: half ? start : end, half_day: half, reason: reason.trim() || undefined }), 'Leave');
    if (r) onDone();
  }

  return (
    <Sheet visible title="Request leave" onClose={onClose} footer={<Btn title="Send for approval" onPress={save} busy={busy === 'leave'} />}>
      <Chips value={type} options={types.map((x) => ({ key: x.id, label: x.name }))} onChange={(x) => { setType(x); setHalf(false); }} />
      <Text style={[k.label, { marginTop: 14 }]}>First day</Text>
      <WhenPicker value={start} onChange={(x) => { setStart(x); if (end < x) setEnd(x); }} time={false} days={60} past={7} />
      {t?.allow_half_days ? (
        <View style={{ marginTop: 12 }}>
          <Chips value={half ? 'h' : 'f'} options={[{ key: 'f', label: 'Full day(s)' }, { key: 'h', label: 'Half day' }]} onChange={(x) => setHalf(x === 'h')} />
        </View>
      ) : null}
      {!half ? (
        <>
          <Text style={[k.label, { marginTop: 14 }]}>Last day</Text>
          <WhenPicker value={end} onChange={setEnd} time={false} days={90} past={7} />
        </>
      ) : null}
      <View style={{ height: 12 }} />
      <Field label="Reason (optional)" value={reason} onChangeText={setReason} multiline />
      <Text style={k.small}>Weekends and public holidays are not counted.</Text>
    </Sheet>
  );
}

const s = StyleSheet.create({
  amount: { fontFamily: paFonts.black, fontSize: 15, color: pa.ink, fontVariant: ['tabular-nums'] },
  balances: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
});
