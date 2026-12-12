import React from 'react';
import { Alert, RefreshControl, ScrollView, Text, View } from 'react-native';
import { api } from '../../api/client';
import { pa } from '../../theme';
import { Btn, Card, Empty, k, Loading, Pill, day, money, useAction, useLoad } from '../sales/kit';

type Sub = {
  id: number; kind: string; status: string; status_label: string; amount: number; frequency: string; frequency_label: string;
  cycles: number; cycles_completed: number; next_billing_at: string | null; last_paid_at: string | null; cancelled_at: string | null;
  plan: { name: string; description: string | null; benefits: string[] } | null;
  can_pause: boolean; can_resume: boolean; can_cancel: boolean;
};

const tone = (s: string) => (s === 'active' ? 'go' : s === 'paused' || s === 'pending' ? 'wait' : s === 'failed' ? 'stop' : 'muted');

/** My plans and recurring payments: pause, resume or cancel (same as Account → Subscriptions on the website). */
export default function SubscriptionsScreen() {
  const { data, setData, error, refreshing, reload } = useLoad<{ data: Sub[]; card_on_file: { gateway: string; saved_at: string } | null }>('/subscriptions');
  const { busy, run } = useAction();

  async function act(s: Sub, what: 'pause' | 'resume' | 'cancel') {
    const go = async () => {
      const r = await run<{ data: Sub }>(what + s.id, () => api.post(`/subscriptions/${s.id}/${what}`, {}));
      if (r && data) setData({ ...data, data: data.data.map((x) => (x.id === s.id ? r.data : x)) });
    };
    if (what === 'cancel') {
      Alert.alert('Cancel this plan?', 'No further payments will be taken. This cannot be undone.', [
        { text: 'Keep it', style: 'cancel' },
        { text: 'Cancel plan', style: 'destructive', onPress: go },
      ]);
    } else go();
  }

  return (
    <ScrollView style={{ flex: 1, backgroundColor: pa.paper }} contentContainerStyle={{ padding: 16, paddingBottom: 40 }} refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => reload(true)} tintColor={pa.signal} />}>
      {!data ? (
        <Loading error={error} onRetry={() => reload()} />
      ) : data.data.length ? (
        <>
          {data.card_on_file ? <Text style={[k.small, { marginBottom: 10 }]}>Card on file saved {day(data.card_on_file.saved_at)}.</Text> : null}
          {data.data.map((s) => (
            <Card key={s.id}>
              <View style={{ flexDirection: 'row', gap: 8 }}>
                <View style={{ flex: 1 }}>
                  <Text style={k.strong}>{s.plan?.name ?? 'Plan'}</Text>
                  <Text style={k.small}>{money(s.amount, 2)} · {s.frequency_label}{s.cycles ? ` · ${s.cycles_completed}/${s.cycles} payments` : ''}</Text>
                </View>
                <Pill text={s.status_label} tone={tone(s.status)} />
              </View>
              {s.plan?.benefits?.length ? s.plan.benefits.slice(0, 4).map((b) => <Text key={b} style={[k.small, { marginTop: 3 }]}>✓ {b}</Text>) : null}
              <Text style={[k.small, { marginTop: 8 }]}>
                {s.next_billing_at && s.status === 'active' ? `Next payment ${day(s.next_billing_at)}` : ''}
                {s.last_paid_at ? `${s.next_billing_at && s.status === 'active' ? ' · ' : ''}Last paid ${day(s.last_paid_at)}` : ''}
                {s.cancelled_at ? `Cancelled ${day(s.cancelled_at)}` : ''}
              </Text>
              {s.can_pause || s.can_resume || s.can_cancel ? (
                <View style={{ flexDirection: 'row', gap: 8, marginTop: 12 }}>
                  {s.can_pause ? <Btn small title="Pause" icon="pause" tone="ghost" onPress={() => act(s, 'pause')} busy={busy === 'pause' + s.id} /> : null}
                  {s.can_resume ? <Btn small title="Resume" icon="play" tone="go" onPress={() => act(s, 'resume')} busy={busy === 'resume' + s.id} /> : null}
                  {s.can_cancel ? <Btn small title="Cancel" tone="danger" onPress={() => act(s, 'cancel')} busy={busy === 'cancel' + s.id} /> : null}
                </View>
              ) : null}
            </Card>
          ))}
        </>
      ) : (
        <Empty icon="repeat" text="You have no plans or recurring payments." />
      )}
    </ScrollView>
  );
}
