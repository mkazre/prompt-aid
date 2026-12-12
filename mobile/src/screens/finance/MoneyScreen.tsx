import React, { useState } from 'react';
import { Alert, RefreshControl, ScrollView, StyleSheet, Text, View } from 'react-native';
import { api } from '../../api/client';
import { PaHero } from '../../components/pa';
import { pa, paFonts } from '../../theme';
import { Btn, Card, Chips, Empty, Field, k, Loading, Pill, Section, Sheet, Stat, day, money, useAction, useLoad } from '../sales/kit';

type Summary = {
  gross: number; commission: number; fees: number; refunds: number; net: number; cash_collected: number;
  balance: number; on_hold: number; available: number; in_payout: number; pending_payout: number; paid_out: number; paid_out_total: number;
  counts: { items: number; refunds: number; payouts_paid: number; payouts_open: number };
};
type Item = { date: string; service: string; description: string; gross: number; commission: number; refunded: number; net: number; cash: boolean };
type Payout = { id: number; reference: string; amount: number; status: string; period_start: string | null; period_end: string | null; paid_at: string | null; bank_reference: string | null; failed_reason: string | null };
type Earnings = { account: { key: string; label: string }; range: string; summary: Summary; items: Item[]; payouts: Payout[]; accounts: { key: string; label: string }[] };
type Bank = { account_holder: string; bank_name: string; branch_code: string | null; account_number_masked: string; bank_account_type: string; verified: boolean; verified_at: string | null } | null;

const PERIODS = [
  { key: 'week', label: 'This week' },
  { key: 'month', label: 'This month' },
  { key: 'last_month', label: 'Last month' },
  { key: 'year', label: 'This year' },
];

const payTone = (s: string) => (s === 'paid' ? 'go' : s === 'failed' || s === 'cancelled' ? 'stop' : 'wait');

/** Earnings, payouts and bank details for doctors, drivers, clinics and pharmacies (same ledger as the website). */
export default function MoneyScreen() {
  const [period, setPeriod] = useState('month');
  const [account, setAccount] = useState<string | null>(null);
  const params = { period, ...(account ? { account } : {}) };
  const { data, error, refreshing, reload } = useLoad<{ data: Earnings }>('/finance/earnings', params);
  const bank = useLoad<{ data: Bank; banks: string[]; account_types: Record<string, string> }>('/finance/payout-account', account ? { account } : undefined);
  const [editBank, setEditBank] = useState(false);
  const e = data?.data;

  return (
    <ScrollView style={{ flex: 1, backgroundColor: pa.paper }} contentContainerStyle={{ padding: 16, paddingBottom: 40 }} refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => { reload(true); bank.reload(); }} tintColor={pa.signal} />}>
      {e && e.accounts.length > 1 ? (
        <View style={{ marginBottom: 10 }}>
          <Chips wrap={false} value={account ?? e.account.key} options={e.accounts.map((a) => ({ key: a.key, label: a.label }))} onChange={setAccount} />
        </View>
      ) : null}
      <Chips wrap={false} value={period} options={PERIODS} onChange={setPeriod} />
      {!e ? (
        <Loading error={error} onRetry={() => reload()} />
      ) : (
        <>
          <PaHero style={{ marginTop: 12 }}>
            <Text style={s.heroK}>Net earnings · {e.range}</Text>
            <Text style={s.heroBig}>{money(e.summary.net, 2)}</Text>
            <Text style={s.heroSub}>{e.summary.counts.items} item{e.summary.counts.items === 1 ? '' : 's'} · gross {money(e.summary.gross, 2)} · fees {money(e.summary.commission + e.summary.fees, 2)}</Text>
          </PaHero>
          <View style={s.grid}>
            <Stat label="Available" value={money(e.summary.available, 2)} tone="go" sub="for the next payout" />
            <Stat label="On hold" value={money(e.summary.on_hold, 2)} sub="clearing" />
          </View>
          <View style={s.grid}>
            <Stat label="Paid out" value={money(e.summary.paid_out, 2)} sub="this period" />
            {e.summary.cash_collected ? <Stat label="Cash collected" value={money(e.summary.cash_collected, 2)} tone="wait" /> : <Stat label="Refunds" value={money(e.summary.refunds, 2)} />}
          </View>

          <Section title="Bank details" right={<Text style={k.link} onPress={() => setEditBank(true)}>{bank.data?.data ? 'Change' : 'Add'}</Text>}>
            <Card>
              {bank.data?.data ? (
                <View style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}>
                  <View style={{ flex: 1 }}>
                    <Text style={k.strong}>{bank.data.data.bank_name} · {bank.data.data.account_number_masked}</Text>
                    <Text style={k.small}>{bank.data.data.account_holder}</Text>
                  </View>
                  <Pill text={bank.data.data.verified ? 'Verified' : 'Being checked'} tone={bank.data.data.verified ? 'go' : 'wait'} />
                </View>
              ) : (
                <Text style={k.muted}>Add your bank account so we can pay you.</Text>
              )}
            </Card>
          </Section>

          <Section title="Payouts">
            {e.payouts.length ? (
              <Card style={{ paddingVertical: 4 }}>
                {e.payouts.map((p, i) => (
                  <View key={p.id} style={[s.line, i === e.payouts.length - 1 && { borderBottomWidth: 0 }]}>
                    <View style={{ flex: 1 }}>
                      <Text style={k.strong}>{p.reference}</Text>
                      <Text style={k.small}>{p.period_start && p.period_end ? `${p.period_start} – ${p.period_end}` : ''}{p.paid_at ? ` · paid ${day(p.paid_at)}` : ''}</Text>
                      {p.failed_reason ? <Text style={[k.small, { color: pa.signalInk }]}>{p.failed_reason}</Text> : null}
                    </View>
                    <View style={{ alignItems: 'flex-end', gap: 4 }}>
                      <Text style={s.amt}>{money(p.amount, 2)}</Text>
                      <Pill text={p.status.replace(/_/g, ' ')} tone={payTone(p.status)} />
                    </View>
                  </View>
                ))}
              </Card>
            ) : (
              <Empty icon="send" text="No payouts yet." />
            )}
          </Section>

          <Section title="Earnings">
            {e.items.length ? (
              <Card style={{ paddingVertical: 4 }}>
                {e.items.slice(0, 60).map((it, i) => (
                  <View key={i} style={[s.line, i === Math.min(e.items.length, 60) - 1 && { borderBottomWidth: 0 }]}>
                    <View style={{ flex: 1 }}>
                      <Text style={k.strong} numberOfLines={1}>{it.description || it.service}</Text>
                      <Text style={k.small}>{day(it.date)}{it.commission ? ` · fee ${money(it.commission, 2)}` : ''}{it.refunded ? ` · refunded ${money(it.refunded, 2)}` : ''}{it.cash ? ' · cash' : ''}</Text>
                    </View>
                    <Text style={s.amt}>{money(it.net, 2)}</Text>
                  </View>
                ))}
              </Card>
            ) : (
              <Empty icon="dollar-sign" text="No earnings in this period." />
            )}
          </Section>
        </>
      )}
      {editBank && bank.data ? (
        <BankSheet banks={bank.data.banks} types={bank.data.account_types} current={bank.data.data} account={account} onClose={() => setEditBank(false)} onDone={() => { setEditBank(false); bank.reload(); }} />
      ) : null}
    </ScrollView>
  );
}

function BankSheet({ banks, types, current, account, onClose, onDone }: { banks: string[]; types: Record<string, string>; current: Bank; account: string | null; onClose: () => void; onDone: () => void }) {
  const { busy, run } = useAction();
  const [holder, setHolder] = useState(current?.account_holder ?? '');
  const [bankName, setBankName] = useState<string | null>(current?.bank_name ?? null);
  const [branch, setBranch] = useState(current?.branch_code ?? '');
  const [number, setNumber] = useState('');
  const [type, setType] = useState<string | null>(current?.bank_account_type ?? 'cheque');

  async function save() {
    if (!holder.trim() || !bankName || !number.trim() || !type) return Alert.alert('Almost there', 'Fill in the account holder, bank, account number and type.');
    const r = await run('bank', () => api.post('/finance/payout-account', { account: account ?? undefined, account_holder: holder.trim(), bank_name: bankName, branch_code: branch.trim() || undefined, account_number: number.replace(/\s/g, ''), bank_account_type: type }), 'Bank details');
    if (r) onDone();
  }

  return (
    <Sheet visible title="Bank details" onClose={onClose} footer={<Btn title="Save" onPress={save} busy={busy === 'bank'} />}>
      <Field label="Account holder" value={holder} onChangeText={setHolder} />
      <Text style={k.label}>Bank</Text>
      <Chips value={bankName} options={banks.map((b) => ({ key: b, label: b }))} onChange={setBankName} />
      <View style={{ height: 12 }} />
      <Field label="Account number" keyboardType="number-pad" value={number} onChangeText={setNumber} placeholder={current ? `Currently ${current.account_number_masked}` : ''} />
      <Field label="Branch code (optional)" keyboardType="number-pad" value={branch} onChangeText={setBranch} />
      <Chips value={type} options={Object.entries(types).map(([key, label]) => ({ key, label }))} onChange={setType} />
      <Text style={[k.small, { marginTop: 12 }]}>New bank details are checked by our finance team before the next payout.</Text>
    </Sheet>
  );
}

const s = StyleSheet.create({
  heroK: { fontFamily: paFonts.bold, fontSize: 11, letterSpacing: 1, textTransform: 'uppercase', color: 'rgba(255,255,255,0.7)' },
  heroBig: { fontFamily: paFonts.black, fontSize: 32, color: '#fff', marginTop: 4, fontVariant: ['tabular-nums'] },
  heroSub: { fontFamily: paFonts.medium, fontSize: 12, color: 'rgba(255,255,255,0.75)', marginTop: 4 },
  grid: { flexDirection: 'row', gap: 8, marginTop: 10 },
  line: { flexDirection: 'row', alignItems: 'center', gap: 10, paddingVertical: 10, borderBottomWidth: StyleSheet.hairlineWidth, borderBottomColor: pa.line },
  amt: { fontFamily: paFonts.bold, fontSize: 14, color: pa.ink, fontVariant: ['tabular-nums'] },
});
