import React, { useCallback, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { useFocusEffect } from '@react-navigation/native';
import { api } from '../api/client';
import { pa, paFonts, paRadius, paShadow } from '../theme';

type ReqStats = { received: number; accepted: number; declined: number; missed: number; acceptance_rate: number | null; avg_response_seconds: number | null };
type DoctorStats = {
  requests?: { today: ReqStats; week: ReqStats };
  consults_completed?: { today: number; month: number };
  earnings?: { today?: number; month?: number } | null;
  rating?: { avg: number; count: number };
  pending_confirmation?: number;
};

const money = (n?: number) => (n === undefined || n === null ? '—' : 'R' + Math.round(n).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ' '));
const secs = (s: number | null | undefined) => (s === null || s === undefined ? '—' : s < 60 ? `${s}s` : `${Math.round(s / 60)} min`);

/** "How am I doing" for doctors: the same live numbers as the website dashboard (GET /dashboard/stats). */
export default function ProviderStatsCard({ onMoney }: { onMoney?: () => void }) {
  const [d, setD] = useState<DoctorStats | null>(null);

  useFocusEffect(
    useCallback(() => {
      api.get<{ data: DoctorStats }>('/dashboard/stats').then(({ data }) => setD(data.data ?? null)).catch(() => {});
    }, []),
  );

  if (!d || !d.requests) return null;
  const w = d.requests.week;

  return (
    <View style={s.card}>
      <View style={s.head}>
        <Text style={s.title}>This week</Text>
        {onMoney ? (
          <Pressable onPress={onMoney} hitSlop={8}>
            <Text style={s.link}>Earnings & payouts →</Text>
          </Pressable>
        ) : null}
      </View>
      <View style={s.row}>
        <Tile label="Accepted" value={w.acceptance_rate !== null ? `${w.acceptance_rate}%` : '—'} sub={`${w.accepted} of ${w.received} requests`} good={(w.acceptance_rate ?? 100) >= 70} />
        <Tile label="Response" value={secs(w.avg_response_seconds)} sub="average" />
        <Tile label="Missed" value={String(w.missed)} sub="requests" bad={w.missed > 0} />
      </View>
      <View style={s.row}>
        <Tile label="Consults" value={String(d.consults_completed?.month ?? 0)} sub="this month" />
        <Tile label="Earned" value={money(d.earnings?.month)} sub="this month" />
        <Tile label="Rating" value={d.rating?.count ? `${d.rating.avg}★` : '—'} sub={`${d.rating?.count ?? 0} reviews`} />
      </View>
    </View>
  );
}

function Tile({ label, value, sub, good, bad }: { label: string; value: string; sub: string; good?: boolean; bad?: boolean }) {
  return (
    <View style={s.tile}>
      <Text style={s.tLabel}>{label}</Text>
      <Text style={[s.tValue, good && { color: pa.go }, bad && { color: pa.signal }]} numberOfLines={1} adjustsFontSizeToFit>{value}</Text>
      <Text style={s.tSub} numberOfLines={1}>{sub}</Text>
    </View>
  );
}

const s = StyleSheet.create({
  card: { backgroundColor: pa.surface, borderRadius: paRadius.md, borderWidth: 1, borderColor: pa.lineSoft, padding: 14, marginBottom: 14, ...paShadow },
  head: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', marginBottom: 10 },
  title: { fontFamily: paFonts.bold, fontSize: 12, letterSpacing: 0.9, textTransform: 'uppercase', color: pa.muted },
  link: { fontFamily: paFonts.bold, fontSize: 13, color: pa.signal },
  row: { flexDirection: 'row', gap: 8, marginBottom: 8 },
  tile: { flex: 1, backgroundColor: pa.paper, borderRadius: 12, padding: 10 },
  tLabel: { fontFamily: paFonts.semibold, fontSize: 10, textTransform: 'uppercase', letterSpacing: 0.5, color: pa.muted },
  tValue: { fontFamily: paFonts.black, fontSize: 18, color: pa.ink, marginTop: 2 },
  tSub: { fontFamily: paFonts.regular, fontSize: 11, color: pa.muted },
});
