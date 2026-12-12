import React, { useEffect, useState } from 'react';
import { Alert, Pressable, RefreshControl, ScrollView, StyleSheet, Text, View } from 'react-native';
import { Feather } from '@expo/vector-icons';
import { api } from '../../api/client';
import { useAuth } from '../../context/AuthContext';
import { PaAvatar } from '../../components/pa';
import { pa, paFonts } from '../../theme';
import { Btn, Card, Chips, Empty, Field, IconBtn, k, Loading, Page, Pill, Section, Segmented, Sheet, ago, day, useAction, useLoad, when } from './kit';

type Chat = { id: number; type: string; title: string; unread: number; last_at: string | null; preview: string | null };
type Announcement = {
  id: number; title: string; body: string; priority: string; priority_label: string; audience: string; by: string | null; at: string | null;
  expires_at: string | null; requires_ack: boolean; new: boolean; acknowledged_at: string | null;
};
type Report = {
  id: number; date: string; status: string; status_label: string; achievements: string | null; challenges: string | null; plan_tomorrow: string | null;
  support_needed: string | null; submitted_at: string | null; is_late: boolean; reviewer: string | null; reviewed_at: string | null; review_note: string | null;
};
type ReportData = { date: string; report: Report | null; locked: boolean; metrics: [string, string][]; deadline: string; due: string; min: string; history: { date: string; status: string; status_label: string; is_late: boolean }[] };
export type Badges = { chat: number; announcements: number; pending_ack: number; report_due: number };

type Tab = 'chats' | 'news' | 'report';

/** Team: chats with oversight, announcements to acknowledge and my daily report. */
export default function TeamScreen({ navigation, route }: any) {
  const { user } = useAuth();
  const f = user?.features ?? {};
  const tabs: { key: Tab; label: string }[] = [
    ...(f.chat ? [{ key: 'chats' as Tab, label: 'Chats' }] : []),
    ...(f.announcements ? [{ key: 'news' as Tab, label: 'News' }] : []),
    ...(f.daily_report ? [{ key: 'report' as Tab, label: 'My report' }] : []),
  ];
  const [tab, setTab] = useState<Tab>(route.params?.tab ?? tabs[0]?.key ?? 'news');
  const { data: badges, reload: reloadBadges } = useLoad<Badges>('/staff/badges');
  const [newChat, setNewChat] = useState(false);

  useEffect(() => {
    if (route.params?.tab) setTab(route.params.tab);
  }, [route.params?.tab]);

  return (
    <Page
      title="Team"
      scroll={false}
      right={tab === 'chats' ? <IconBtn icon="edit" label="New chat" onPress={() => setNewChat(true)} /> : undefined}
    >
      {tabs.length > 1 ? (
        <Segmented
          style={{ marginHorizontal: 16, marginBottom: 6 }}
          value={tab}
          onChange={(t) => { setTab(t); reloadBadges(); }}
          options={tabs.map((t) => ({ ...t, badge: t.key === 'chats' ? badges?.chat : t.key === 'news' ? (badges?.announcements || badges?.pending_ack) : badges?.report_due }))}
        />
      ) : null}
      {tabs.length === 0 ? (
        <View style={{ padding: 16 }}><Empty icon="users" text="Team features are not switched on for your login yet." /></View>
      ) : tab === 'chats' ? (
        <ChatList navigation={navigation} />
      ) : tab === 'news' ? (
        <News onSeen={reloadBadges} />
      ) : (
        <DailyReport onSaved={reloadBadges} />
      )}
      {newChat ? <NewChatSheet onClose={() => setNewChat(false)} onOpen={(id, title) => { setNewChat(false); navigation.navigate('TeamChat', { id, title }); }} /> : null}
    </Page>
  );
}

function Scroll({ children, refreshing, onRefresh }: { children: React.ReactNode; refreshing: boolean; onRefresh: () => void }) {
  return (
    <ScrollView contentContainerStyle={{ padding: 16, paddingTop: 8, paddingBottom: 40 }} refreshControl={<RefreshControl refreshing={refreshing} onRefresh={onRefresh} tintColor={pa.signal} />} keyboardShouldPersistTaps="handled">
      {children}
    </ScrollView>
  );
}

function ChatList({ navigation }: any) {
  const { data, error, refreshing, reload } = useLoad<{ policy: string; data: Chat[] }>('/staff/chats');
  return (
    <Scroll refreshing={refreshing} onRefresh={() => reload(true)}>
      {!data ? (
        <Loading error={error} onRetry={() => reload()} />
      ) : (
        <>
          {data.data.length ? (
            <Card style={{ paddingVertical: 2, paddingHorizontal: 12 }}>
              {data.data.map((c, i) => (
                <Pressable key={c.id} onPress={() => navigation.navigate('TeamChat', { id: c.id, title: c.title })} style={({ pressed }) => [s.chat, i === data.data.length - 1 && { borderBottomWidth: 0 }, pressed && { opacity: 0.7 }]}>
                  {c.type === 'department' ? (
                    <View style={s.groupIcon}><Feather name="users" size={18} color="#fff" /></View>
                  ) : (
                    <PaAvatar name={c.title} size={42} />
                  )}
                  <View style={{ flex: 1 }}>
                    <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
                      <Text style={[k.strong, { flex: 1 }]} numberOfLines={1}>{c.title}</Text>
                      <Text style={k.small}>{c.last_at ? ago(c.last_at) : ''}</Text>
                    </View>
                    <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8, marginTop: 2 }}>
                      <Text style={[k.small, { flex: 1 }, c.unread ? { color: pa.ink, fontFamily: paFonts.semibold } : null]} numberOfLines={1}>{c.preview ?? 'No messages yet'}</Text>
                      {c.unread ? <View style={s.unread}><Text style={s.unreadText}>{c.unread}</Text></View> : null}
                    </View>
                  </View>
                </Pressable>
              ))}
            </Card>
          ) : (
            <Empty icon="message-circle" text="No chats yet. Tap the pen to message a colleague." />
          )}
          <View style={s.policy}>
            <Feather name="shield" size={14} color={pa.muted} />
            <Text style={[k.small, { flex: 1 }]}>{data.policy}</Text>
          </View>
        </>
      )}
    </Scroll>
  );
}

function NewChatSheet({ onClose, onOpen }: { onClose: () => void; onOpen: (id: number, title: string) => void }) {
  const { data } = useLoad<{ data: { id: number; name: string }[] }>('/staff/chats/people');
  const { busy, run } = useAction();
  const [q, setQ] = useState('');
  const list = (data?.data ?? []).filter((p) => p.name.toLowerCase().includes(q.trim().toLowerCase()));
  async function start(id: number) {
    const r = await run<{ id: number; title: string }>('p' + id, () => api.post('/staff/chats/direct', { user_id: id }));
    if (r) onOpen(r.id, r.title);
  }
  return (
    <Sheet visible title="New chat" onClose={onClose}>
      <Field value={q} onChangeText={setQ} placeholder="Search colleagues" autoCorrect={false} />
      {!data ? <Loading /> : list.length ? list.map((p) => (
        <Pressable key={p.id} onPress={() => start(p.id)} style={({ pressed }) => [s.person, pressed && { opacity: 0.6 }]}>
          <PaAvatar name={p.name} size={36} />
          <Text style={[k.strong, { flex: 1 }]}>{p.name}</Text>
          {busy === 'p' + p.id ? <Text style={k.small}>Opening…</Text> : <Feather name="chevron-right" size={18} color={pa.muted2} />}
        </Pressable>
      )) : <Text style={k.muted}>Nobody found.</Text>}
    </Sheet>
  );
}

function News({ onSeen }: { onSeen: () => void }) {
  const { data, setData, error, refreshing, reload } = useLoad<{ data: Announcement[] }>('/staff/announcements');
  const { busy, run } = useAction();
  useEffect(() => {
    if (data) onSeen();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [data]);

  async function ack(a: Announcement) {
    const r = await run('ack' + a.id, () => api.post(`/staff/announcements/${a.id}/acknowledge`, {}));
    if (r && data) {
      setData({ data: data.data.map((x) => (x.id === a.id ? { ...x, acknowledged_at: new Date().toISOString() } : x)) });
      onSeen();
    }
  }

  return (
    <Scroll refreshing={refreshing} onRefresh={() => reload(true)}>
      {!data ? (
        <Loading error={error} onRetry={() => reload()} />
      ) : data.data.length ? (
        data.data.map((a) => (
          <Card key={a.id} style={a.priority === 'urgent' ? { borderColor: pa.signal, borderWidth: 1.5 } : a.priority === 'important' ? { borderColor: pa.beaconLine } : undefined}>
            <View style={{ flexDirection: 'row', gap: 6, flexWrap: 'wrap', marginBottom: 6 }}>
              {a.priority !== 'normal' ? <Pill text={a.priority_label} tone={a.priority === 'urgent' ? 'stop' : 'wait'} /> : null}
              {a.new ? <Pill text="New" tone="info" /> : null}
              <Pill text={a.audience} />
            </View>
            <Text style={[k.strong, { fontSize: 16 }]}>{a.title}</Text>
            <Text style={[k.body, { marginTop: 6 }]}>{a.body}</Text>
            <Text style={[k.small, { marginTop: 8 }]}>{a.by ? a.by + ' · ' : ''}{when(a.at)}{a.expires_at ? ' · until ' + day(a.expires_at) : ''}</Text>
            {a.requires_ack ? (
              a.acknowledged_at ? (
                <Text style={[k.small, { color: pa.go, marginTop: 10, fontFamily: paFonts.semibold }]}>✓ You confirmed you read this</Text>
              ) : (
                <Btn small title="I have read this" icon="check" onPress={() => ack(a)} busy={busy === 'ack' + a.id} style={{ marginTop: 12, alignSelf: 'flex-start' }} />
              )
            ) : null}
          </Card>
        ))
      ) : (
        <Empty icon="volume-2" text="No announcements right now." />
      )}
    </Scroll>
  );
}

function DailyReport({ onSaved }: { onSaved: () => void }) {
  const [date, setDate] = useState<string | null>(null);
  const { data, error, refreshing, reload } = useLoad<ReportData>('/staff/daily-report', date ? { date } : undefined);
  const { busy, run } = useAction();
  const [f, setF] = useState({ achievements: '', challenges: '', plan_tomorrow: '', support_needed: '' });
  const [loadedFor, setLoadedFor] = useState('');

  useEffect(() => {
    if (data && loadedFor !== data.date + (data.report?.id ?? '')) {
      const r = data.report;
      setF({ achievements: r?.achievements ?? '', challenges: r?.challenges ?? '', plan_tomorrow: r?.plan_tomorrow ?? '', support_needed: r?.support_needed ?? '' });
      setLoadedFor(data.date + (data.report?.id ?? ''));
    }
  }, [data, loadedFor]);

  async function save(submit: boolean) {
    if (submit && !f.achievements.trim()) return Alert.alert('Almost there', 'Say what you achieved today before submitting.');
    const r = await run('save' + submit, () => api.post('/staff/daily-report', { ...f, date: data?.date, submit }), submit ? 'Daily report' : undefined);
    if (r) {
      setLoadedFor('');
      reload();
      onSaved();
    }
  }

  const set = (key: keyof typeof f) => (v: string) => setF((x) => ({ ...x, [key]: v }));
  const r = data?.report;

  return (
    <Scroll refreshing={refreshing} onRefresh={() => reload(true)}>
      {!data ? (
        <Loading error={error} onRetry={() => reload()} />
      ) : (
        <>
          <Chips
            wrap={false}
            value={data.date}
            onChange={(x) => { setDate(x); setLoadedFor(''); }}
            options={[...new Set([data.date, ...data.history.map((h) => h.date)])].filter((x) => x >= data.min).slice(0, 8).map((x) => ({ key: x, label: day(x) }))}
          />
          <Card style={{ marginTop: 12 }}>
            <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
              <Text style={[k.strong, { flex: 1 }]}>{day(data.date)}</Text>
              <Pill text={r ? r.status_label : 'Not started'} tone={r?.status === 'reviewed' ? 'go' : r?.status === 'submitted' ? 'info' : 'wait'} />
              {r?.is_late ? <Pill text="Late" tone="stop" /> : null}
            </View>
            <Text style={[k.small, { marginTop: 4 }]}>Due by {data.due}. Your numbers are filled in for you.</Text>
            <View style={{ marginTop: 10 }}>
              {data.metrics.map(([label, value]) => (
                <View key={label} style={s.metric}>
                  <Text style={s.metricK}>{label}</Text>
                  <Text style={s.metricV}>{value}</Text>
                </View>
              ))}
            </View>
          </Card>

          {r?.review_note ? (
            <Card style={{ backgroundColor: pa.goWash, borderColor: pa.goWash }}>
              <Text style={k.strong}>Feedback from {r.reviewer ?? 'your manager'}</Text>
              <Text style={[k.body, { marginTop: 4 }]}>{r.review_note}</Text>
            </Card>
          ) : null}

          <Section title="Your report">
            <Field label="What I achieved" value={f.achievements} onChangeText={set('achievements')} multiline editable={!data.locked} />
            <Field label="Challenges" value={f.challenges} onChangeText={set('challenges')} multiline editable={!data.locked} />
            <Field label="Plan for tomorrow" value={f.plan_tomorrow} onChangeText={set('plan_tomorrow')} multiline editable={!data.locked} />
            <Field label="Support I need" value={f.support_needed} onChangeText={set('support_needed')} multiline editable={!data.locked} />
          </Section>
          {data.locked ? (
            <Text style={k.muted}>Submitted {r?.submitted_at ? when(r.submitted_at) : ''}. Submitted reports cannot be changed.</Text>
          ) : (
            <View style={{ flexDirection: 'row', gap: 10 }}>
              <Btn title="Save draft" tone="ghost" onPress={() => save(false)} busy={busy === 'savefalse'} style={{ flex: 1 }} />
              <Btn title="Submit" icon="send" onPress={() => save(true)} busy={busy === 'savetrue'} style={{ flex: 1.4 }} />
            </View>
          )}
        </>
      )}
    </Scroll>
  );
}

const s = StyleSheet.create({
  chat: { flexDirection: 'row', alignItems: 'center', gap: 12, paddingVertical: 12, borderBottomWidth: StyleSheet.hairlineWidth, borderBottomColor: pa.line },
  groupIcon: { width: 42, height: 42, borderRadius: 21, backgroundColor: pa.info, alignItems: 'center', justifyContent: 'center' },
  unread: { minWidth: 20, height: 20, borderRadius: 10, paddingHorizontal: 6, backgroundColor: pa.signal, alignItems: 'center', justifyContent: 'center' },
  unreadText: { fontFamily: paFonts.bold, fontSize: 11, color: '#fff' },
  policy: { flexDirection: 'row', gap: 8, marginTop: 14, paddingHorizontal: 4 },
  person: { flexDirection: 'row', alignItems: 'center', gap: 12, paddingVertical: 10, borderBottomWidth: StyleSheet.hairlineWidth, borderBottomColor: pa.line },
  metric: { flexDirection: 'row', gap: 12, paddingVertical: 7, borderTopWidth: StyleSheet.hairlineWidth, borderTopColor: pa.line },
  metricK: { width: 110, fontFamily: paFonts.semibold, fontSize: 12, color: pa.muted },
  metricV: { flex: 1, fontFamily: paFonts.medium, fontSize: 13, color: pa.ink },
});
