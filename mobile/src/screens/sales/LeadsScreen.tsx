import React, { useCallback, useEffect, useRef, useState } from 'react';
import { ActivityIndicator, FlatList, RefreshControl, ScrollView, StyleSheet, Text, View } from 'react-native';
import { useFocusEffect } from '@react-navigation/native';
import { Feather } from '@expo/vector-icons';
import { api, apiErrorMessage } from '../../api/client';
import { useAuth } from '../../context/AuthContext';
import { pa, paFonts } from '../../theme';
import { Card, Chips, Empty, Field, IconBtn, k, Loading, Page, Pill, Segmented, Stat, ago, money, useLoad } from './kit';

export type LeadRow = {
  id: number; reference: string; name: string; company: string | null; label: string; title: string | null; email: string | null; phone: string | null;
  website: string | null; city: string | null; province: string | null; segment: string | null; segment_label: string | null; value: number | null;
  status: { id: number; name: string; color: string | null } | null; state: string; open: boolean; lost_reason: string | null;
  assignee: { id: number; name: string } | null; department: string | null; source: string | null; last_contacted_at: string | null; created_at: string | null;
};

export type Deal = {
  id: number; number: string; name: string; label: string; customer: string | null; contact_id: number | null; lead_id: number | null;
  owner: string | null; owner_id: number | null; stage: { id: number; name: string; color: string | null } | null;
  amount: number; probability: number; weighted: number; close_date: string | null; overdue: boolean; days_in_stage: number | null;
  status: string; status_label: string; type: string; next_step: string | null; lost_reason: string | null; approval: string | null;
};

type Pipeline = {
  can_manage: boolean; scope: 'mine' | 'team';
  stages: { id: number; name: string; color: string | null; probability: number; total: number; deals: Deal[] }[];
  totals: { open: number; weighted: number; count: number; overdue: number };
};

/** Leads (CRM) and my pipeline (Sales) — the "Leads" tab. */
export default function LeadsScreen({ navigation, route }: any) {
  const { user } = useAuth();
  const canLeads = user?.features?.leads !== false;
  const canPipe = !!user?.features?.pipeline;
  const [tab, setTab] = useState<'leads' | 'pipeline'>(route.params?.tab ?? (canLeads ? 'leads' : 'pipeline'));
  const { data: meta } = useLoad<{ can_manage: boolean }>(canLeads ? '/staff/leads/meta' : null);

  return (
    <Page
      title={tab === 'leads' ? 'Leads' : 'Pipeline'}
      scroll={false}
      right={tab === 'leads' && meta?.can_manage ? <IconBtn icon="plus" label="Add lead" onPress={() => navigation.navigate('LeadForm')} /> : undefined}
    >
      {canLeads && canPipe ? (
        <Segmented style={{ marginHorizontal: 16, marginBottom: 6 }} value={tab} onChange={setTab} options={[{ key: 'leads', label: 'Leads' }, { key: 'pipeline', label: 'Pipeline' }]} />
      ) : null}
      {tab === 'leads' ? <LeadList navigation={navigation} /> : <PipelineView navigation={navigation} />}
    </Page>
  );
}

function LeadList({ navigation }: any) {
  const [filter, setFilter] = useState<'mine' | 'open' | 'closed'>('mine');
  const [q, setQ] = useState('');
  const [rows, setRows] = useState<LeadRow[] | null>(null);
  const [page, setPage] = useState(1);
  const [last, setLast] = useState(1);
  const [total, setTotal] = useState(0);
  const [error, setError] = useState<string | null>(null);
  const [more, setMore] = useState(false);
  const [refreshing, setRefreshing] = useState(false);

  const load = useCallback(
    async (p = 1, pull = false) => {
      if (pull) setRefreshing(true);
      if (p > 1) setMore(true);
      try {
        const { data } = await api.get<{ data: LeadRow[]; meta: { page: number; last_page: number; total: number } }>('/staff/leads', { params: { filter, q, page: p } });
        setRows((r) => (p === 1 ? data.data : [...(r ?? []), ...data.data]));
        setPage(data.meta.page);
        setLast(data.meta.last_page);
        setTotal(data.meta.total);
        setError(null);
      } catch (e) {
        setError(apiErrorMessage(e, 'Could not load leads.'));
        if (p === 1) setRows([]);
      } finally {
        setRefreshing(false);
        setMore(false);
      }
    },
    [filter, q],
  );

  useEffect(() => {
    const t = setTimeout(() => load(1), q ? 350 : 0);
    return () => clearTimeout(t);
  }, [load, q]);

  // Coming back from a lead (status changed, activity logged …) refreshes the list.
  const seen = useRef(false);
  const loadRef = useRef(load);
  loadRef.current = load;
  useFocusEffect(
    useCallback(() => {
      if (seen.current) loadRef.current(1);
      seen.current = true;
    }, []),
  );

  return (
    <FlatList
      data={rows ?? []}
      keyExtractor={(l) => String(l.id)}
      contentContainerStyle={{ padding: 16, paddingTop: 8, paddingBottom: 40 }}
      keyboardShouldPersistTaps="handled"
      refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => load(1, true)} tintColor={pa.signal} />}
      onEndReachedThreshold={0.4}
      onEndReached={() => !more && page < last && load(page + 1)}
      ListHeaderComponent={
        <View style={{ marginBottom: 6 }}>
          <Field value={q} onChangeText={setQ} placeholder="Search company, name, email or phone" autoCorrect={false} returnKeyType="search" />
          <Chips value={filter} onChange={setFilter} options={[{ key: 'mine', label: 'My open leads' }, { key: 'open', label: 'All open' }, { key: 'closed', label: 'Closed' }]} />
          {rows ? <Text style={[k.small, { marginTop: 10 }]}>{total} lead{total === 1 ? '' : 's'}</Text> : null}
        </View>
      }
      ListEmptyComponent={rows === null ? <Loading /> : error ? <Loading error={error} onRetry={() => load(1)} /> : <Empty icon="users" text={q ? `No leads match “${q}”.` : 'No leads here yet.'} />}
      ListFooterComponent={more ? <ActivityIndicator color={pa.signal} style={{ marginVertical: 14 }} /> : null}
      renderItem={({ item: l }) => (
        <Card onPress={() => navigation.navigate('LeadDetail', { id: l.id, title: l.label })}>
          <View style={{ flexDirection: 'row', gap: 10 }}>
            <View style={{ flex: 1 }}>
              <Text style={k.strong} numberOfLines={1}>{l.label}</Text>
              <Text style={k.small} numberOfLines={1}>
                {l.reference}{l.company && l.name ? ' · ' + l.name : ''}{l.city ? ' · ' + l.city : ''}
              </Text>
            </View>
            {l.value ? <Text style={s.value}>{money(l.value)}</Text> : null}
          </View>
          <View style={s.metaRow}>
            {l.open ? <Pill text={l.status?.name ?? l.state} tone="info" color={l.status?.color ?? undefined} /> : <Pill text={l.state} tone={l.lost_reason ? 'stop' : 'go'} />}
            {l.segment_label ? <Pill text={l.segment_label} /> : null}
            <Text style={[k.small, { marginLeft: 'auto' }]}>{l.last_contacted_at ? 'Contacted ' + ago(l.last_contacted_at) : 'Not contacted yet'}</Text>
          </View>
        </Card>
      )}
    />
  );
}

function PipelineView({ navigation }: any) {
  const [scope, setScope] = useState<'mine' | 'team'>('mine');
  const { data, error, refreshing, reload } = useLoad<Pipeline>('/staff/pipeline', { scope });

  return (
    <ScrollView
      contentContainerStyle={{ padding: 16, paddingTop: 8, paddingBottom: 40 }}
      refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => reload(true)} tintColor={pa.signal} />}
    >
      {!data ? (
        <Loading error={error} onRetry={() => reload()} />
      ) : (
        <>
          {data.can_manage ? (
            <Chips value={scope} onChange={setScope} options={[{ key: 'mine', label: 'My deals' }, { key: 'team', label: 'Whole team' }]} />
          ) : null}
          <View style={{ flexDirection: 'row', gap: 8, marginTop: 12 }}>
            <Stat label="Open" value={money(data.totals.open)} sub={`${data.totals.count} deals`} />
            <Stat label="Weighted" value={money(data.totals.weighted)} />
            <Stat label="Overdue" value={String(data.totals.overdue)} tone={data.totals.overdue ? 'stop' : undefined} />
          </View>
          {data.totals.count === 0 ? <View style={{ marginTop: 16 }}><Empty icon="trending-up" text="No open deals. Deals are created from a lead or customer on the website." /></View> : null}
          {data.stages.map((st) =>
            st.deals.length ? (
              <View key={st.id} style={{ marginTop: 18 }}>
                <View style={s.stageHead}>
                  <View style={[s.stageDot, { backgroundColor: st.color && st.color.startsWith('#') ? st.color : pa.info }]} />
                  <Text style={[k.section, { flex: 1 }]}>{st.name} · {st.deals.length}</Text>
                  <Text style={s.stageTotal}>{money(st.total)}</Text>
                </View>
                {st.deals.map((d) => <DealCard key={d.id} d={d} onPress={() => navigation.navigate('DealDetail', { id: d.id, title: d.number })} showOwner={scope === 'team'} />)}
              </View>
            ) : null,
          )}
        </>
      )}
    </ScrollView>
  );
}

export function DealCard({ d, onPress, showOwner }: { d: Deal; onPress?: () => void; showOwner?: boolean }) {
  return (
    <Card onPress={onPress}>
      <View style={{ flexDirection: 'row', gap: 10 }}>
        <View style={{ flex: 1 }}>
          <Text style={k.strong} numberOfLines={1}>{d.name}</Text>
          <Text style={k.small} numberOfLines={1}>{d.number}{d.customer ? ' · ' + d.customer : ''}{showOwner && d.owner ? ' · ' + d.owner : ''}</Text>
        </View>
        <Text style={s.value}>{money(d.amount)}</Text>
      </View>
      <View style={s.metaRow}>
        <Pill text={`${d.probability}%`} tone="info" />
        {d.close_date ? <Pill text={(d.overdue ? 'Overdue · ' : 'Close ') + d.close_date} tone={d.overdue ? 'stop' : 'muted'} /> : null}
        {d.approval ? <Pill text={d.approval} tone="wait" /> : null}
        {d.days_in_stage !== null ? (
          <View style={{ marginLeft: 'auto', flexDirection: 'row', alignItems: 'center', gap: 4 }}>
            <Feather name="clock" size={12} color={pa.muted2} />
            <Text style={k.small}>{d.days_in_stage}d in stage</Text>
          </View>
        ) : null}
      </View>
    </Card>
  );
}

const s = StyleSheet.create({
  value: { fontFamily: paFonts.black, fontSize: 15, color: pa.ink, fontVariant: ['tabular-nums'] },
  metaRow: { flexDirection: 'row', alignItems: 'center', flexWrap: 'wrap', gap: 6, marginTop: 10 },
  stageHead: { flexDirection: 'row', alignItems: 'center', gap: 8, marginBottom: 8 },
  stageDot: { width: 9, height: 9, borderRadius: 5 },
  stageTotal: { fontFamily: paFonts.bold, fontSize: 13, color: pa.ink },
});
