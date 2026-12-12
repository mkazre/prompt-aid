import React, { useState } from 'react';
import { RefreshControl, ScrollView, StyleSheet, Text, View } from 'react-native';
import { pa, paFonts } from '../../theme';
import { Bar, Card, Chips, Empty, k, Loading, Pill, Section, Stat, minutesLabel, money, toneOf, useLoad } from './kit';

export type Perf = {
  month: string; month_label: string; month_to_date: boolean;
  scorecard: {
    score: number | null; band: string; band_color: string;
    rows: { key: string; label: string; unit: string; actual: number; target: number; pct: number | null; detail: string | null }[];
    extra: { hours: number; off_site: number; escalations: number; transport: number; cost_per_visit: number | null };
  } | null;
  sales: { target: number; target_deals: number; target_visits: number; won: number; won_deals: number; visits: number; open_pipeline: number } | null;
  commission: { plan: string; totals: { month: number; unpaid: number; year: number }; items: { id: number; date: string; deal: string | null; customer: string | null; amount: number; rate: number; status: string }[] } | null;
};

function months(n = 6) {
  const out: { key: string; label: string }[] = [];
  const d = new Date();
  for (let i = 0; i < n; i++) {
    const x = new Date(d.getFullYear(), d.getMonth() - i, 1);
    out.push({ key: `${x.getFullYear()}-${String(x.getMonth() + 1).padStart(2, '0')}`, label: i === 0 ? 'This month' : x.toLocaleString('en-ZA', { month: 'short', year: '2-digit' }) });
  }
  return out;
}

const fmt = (v: number, unit: string) => (unit === 'R' || unit === 'rand' ? money(v) : unit === '%' ? `${Math.round(v)}%` : unit === 'h' || unit === 'hours' ? `${Math.round(v * 10) / 10}h` : String(Math.round(v * 10) / 10));

export function ScoreRing({ score, color }: { score: number | null; color: string }) {
  return (
    <View style={[s.ring, { borderColor: color }]}>
      <Text style={[s.ringNum, { color }]}>{score ?? '–'}</Text>
      <Text style={s.ringLabel}>score</Text>
    </View>
  );
}

export const bandColor = (c?: string) => (toneOf(c) === 'go' ? pa.go : toneOf(c) === 'wait' ? '#C98A00' : toneOf(c) === 'stop' ? pa.signal : pa.muted2);

/** My KPI scorecard, sales target and commission for a month. */
export default function PerformanceScreen() {
  const [month, setMonth] = useState(months()[0].key);
  const { data, error, refreshing, reload } = useLoad<Perf>('/staff/performance', { month });

  return (
    <ScrollView style={{ flex: 1, backgroundColor: pa.paper }} contentContainerStyle={{ padding: 16, paddingBottom: 40 }} refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => reload(true)} tintColor={pa.signal} />}>
      <Chips wrap={false} value={month} options={months()} onChange={setMonth} />
      {!data ? (
        <Loading error={error} onRetry={() => reload()} />
      ) : (
        <>
          {data.scorecard ? (
            <Section title={`Scorecard · ${data.month_label}${data.month_to_date ? ' so far' : ''}`}>
              <Card>
                <View style={{ flexDirection: 'row', alignItems: 'center', gap: 16 }}>
                  <ScoreRing score={data.scorecard.score} color={bandColor(data.scorecard.band_color)} />
                  <View style={{ flex: 1, gap: 4 }}>
                    <Pill text={data.scorecard.band} tone={toneOf(data.scorecard.band_color)} />
                    <Text style={k.small}>{minutesLabel(data.scorecard.extra.hours)} on duty · {data.scorecard.extra.off_site} off-site check-ins</Text>
                    {data.scorecard.extra.transport ? <Text style={k.small}>Transport {money(data.scorecard.extra.transport)}{data.scorecard.extra.cost_per_visit ? ` · ${money(data.scorecard.extra.cost_per_visit)} per visit` : ''}</Text> : null}
                  </View>
                </View>
                <View style={{ marginTop: 14, gap: 12 }}>
                  {data.scorecard.rows.map((r) => (
                    <View key={r.key}>
                      <View style={{ flexDirection: 'row', justifyContent: 'space-between', marginBottom: 5 }}>
                        <Text style={s.kpi}>{r.label}</Text>
                        <Text style={s.kpiVal}>{fmt(r.actual, r.unit)} <Text style={k.small}>/ {fmt(r.target, r.unit)}</Text></Text>
                      </View>
                      <Bar pct={r.pct ?? 0} color={(r.pct ?? 0) >= 85 ? pa.go : (r.pct ?? 0) >= 60 ? '#E0A100' : pa.signal} />
                      {r.detail ? <Text style={[k.small, { marginTop: 3 }]}>{r.detail}</Text> : null}
                    </View>
                  ))}
                </View>
              </Card>
            </Section>
          ) : null}

          {data.sales ? (
            <Section title="Sales">
              <Card>
                <View style={{ flexDirection: 'row', justifyContent: 'space-between', marginBottom: 6 }}>
                  <Text style={s.kpi}>Won vs target</Text>
                  <Text style={s.kpiVal}>{money(data.sales.won)} <Text style={k.small}>/ {money(data.sales.target)}</Text></Text>
                </View>
                <Bar pct={data.sales.target ? (data.sales.won / data.sales.target) * 100 : 0} color={pa.go} />
                <View style={{ flexDirection: 'row', gap: 8, marginTop: 14 }}>
                  <Stat label="Deals won" value={`${data.sales.won_deals}${data.sales.target_deals ? '/' + data.sales.target_deals : ''}`} />
                  <Stat label="Visits" value={`${data.sales.visits}${data.sales.target_visits ? '/' + data.sales.target_visits : ''}`} />
                  <Stat label="Pipeline" value={money(data.sales.open_pipeline)} />
                </View>
              </Card>
            </Section>
          ) : null}

          {data.commission ? (
            <Section title={`Commission · ${data.commission.plan}`}>
              <View style={{ flexDirection: 'row', gap: 8, marginBottom: 10 }}>
                <Stat label="This month" value={money(data.commission.totals.month)} />
                <Stat label="Not paid yet" value={money(data.commission.totals.unpaid)} tone="wait" />
                <Stat label="Paid this year" value={money(data.commission.totals.year)} tone="go" />
              </View>
              {data.commission.items.length ? (
                <Card style={{ paddingVertical: 4 }}>
                  {data.commission.items.map((c, i) => (
                    <View key={c.id} style={[s.line, i === data.commission!.items.length - 1 && { borderBottomWidth: 0 }]}>
                      <View style={{ flex: 1 }}>
                        <Text style={s.kpi} numberOfLines={1}>{c.customer ?? c.deal ?? 'Commission'}</Text>
                        <Text style={k.small}>{c.date} · {c.rate}% · {c.status}</Text>
                      </View>
                      <Text style={s.kpiVal}>{money(c.amount, 2)}</Text>
                    </View>
                  ))}
                </Card>
              ) : (
                <Empty icon="dollar-sign" text="No commission earned yet." />
              )}
            </Section>
          ) : null}

          {!data.scorecard && !data.sales && !data.commission ? <View style={{ marginTop: 16 }}><Empty icon="bar-chart-2" text="No performance figures for your login yet." /></View> : null}
        </>
      )}
    </ScrollView>
  );
}

const s = StyleSheet.create({
  ring: { width: 84, height: 84, borderRadius: 42, borderWidth: 7, alignItems: 'center', justifyContent: 'center' },
  ringNum: { fontFamily: paFonts.black, fontSize: 26, fontVariant: ['tabular-nums'] },
  ringLabel: { fontFamily: paFonts.medium, fontSize: 10, color: pa.muted, marginTop: -3 },
  kpi: { fontFamily: paFonts.semibold, fontSize: 13, color: pa.ink },
  kpiVal: { fontFamily: paFonts.bold, fontSize: 13, color: pa.ink, fontVariant: ['tabular-nums'] },
  line: { flexDirection: 'row', alignItems: 'center', gap: 10, paddingVertical: 10, borderBottomWidth: StyleSheet.hairlineWidth, borderBottomColor: pa.line },
});
