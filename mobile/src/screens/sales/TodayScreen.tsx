import React, { useState } from 'react';
import { Alert, Linking, Platform, Pressable, StyleSheet, Text, View } from 'react-native';
import { Feather } from '@expo/vector-icons';
import * as DocumentPicker from 'expo-document-picker';
import { api } from '../../api/client';
import { useAuth } from '../../context/AuthContext';
import { PaHero } from '../../components/pa';
import { pa, paFonts } from '../../theme';
import {
  Btn, Card, Chips, Empty, Field, IconBtn, k, Loading, Page, Pill, Section, Sheet,
  day, gpsFix, hhmm, minutesLabel, money, useAction, useLoad, when,
} from './kit';

export type Visit = {
  id: number; kind: string; kind_label: string; place: string; purpose: string | null; planned_at: string | null;
  status: string; status_label: string; checked_in_at: string | null; checked_out_at: string | null; off_site: boolean;
  distance_m: number | null; outcome: string | null; outcome_label: string | null; notes: string | null; next_step: string | null;
  minutes_on_site: number | null; has_location: boolean; location: { lat: number; lng: number } | null; can_follow_up: boolean;
  opportunity: { id: number; name: string } | null; lead_id: number | null; claimed: boolean;
};

type Shift = { id: number; status: string; status_label: string; started_at: string | null; ended_at: string | null; minutes: number | null; hours: string; plan: string | null };

export type TodayData = {
  date: string; field: boolean; consented: boolean; notice: string; shift: Shift | null; territories: string[];
  on_site: Visit | null; today: Visit[]; missed: Visit[]; done: Visit[]; upcoming: Visit[];
  radius_m: number; transport: boolean; mileage_rate: number;
  daily_report: { status: string; due: string; late: boolean } | null;
  kinds: Record<string, string>; purposes: string[] | Record<string, string>; outcomes: Record<string, string>;
  transport_categories: Record<string, string>;
};

const greeting = () => {
  const h = new Date().getHours();
  return h < 12 ? 'Good morning' : h < 17 ? 'Good afternoon' : 'Good evening';
};

/** Sales / field "Today": the shift, today's visits with GPS check-in and check-out, transport claims. */
export default function TodayScreen({ navigation }: any) {
  const { user } = useAuth();
  const { data, error, refreshing, reload } = useLoad<TodayData>('/staff/today');
  const { busy, run } = useAction();
  const [endOpen, setEndOpen] = useState(false);
  const [endNote, setEndNote] = useState('');
  const [plan, setPlan] = useState('');
  const [out, setOut] = useState<Visit | null>(null);
  const [claim, setClaim] = useState<Visit | null>(null);

  async function consent() {
    const r = await run('consent', () => api.post('/staff/consent', { agree: true }));
    if (r) reload();
  }

  async function startDay() {
    const fix = await gpsFix();
    if (!fix) return;
    const r = await run('start', () => api.post('/staff/shift/start', { ...fix, plan: plan.trim() || undefined }), 'Day started');
    if (r) {
      setPlan('');
      reload();
    }
  }

  async function endDay() {
    const fix = await gpsFix();
    if (!fix) return;
    const r = await run('end', () => api.post('/staff/shift/end', { ...fix, note: endNote.trim() || undefined }), 'Day ended');
    if (r) {
      setEndOpen(false);
      setEndNote('');
      reload();
    }
  }

  async function checkIn(v: Visit) {
    const fix = await gpsFix();
    if (!fix) return;
    const go = async (save: boolean) => {
      const r = await run('in' + v.id, () => api.post(`/staff/visits/${v.id}/check-in`, { ...fix, save_location: save }), 'Checked in');
      if (r) reload();
    };
    if (!v.has_location) {
      Alert.alert('No saved address location', `Save where you are now as ${v.place}'s location for next time?`, [
        { text: 'Just check in', onPress: () => go(false) },
        { text: 'Save & check in', onPress: () => go(true) },
      ]);
      return;
    }
    go(false);
  }

  function cancelVisit(v: Visit) {
    Alert.alert('Cancel this visit?', v.place, [
      { text: 'Keep it', style: 'cancel' },
      {
        text: 'Cancel visit',
        style: 'destructive',
        onPress: async () => {
          const r = await run('cancel' + v.id, () => api.post(`/staff/visits/${v.id}/cancel`, {}));
          if (r) reload();
        },
      },
    ]);
  }

  function directions(v: Visit) {
    if (!v.location) return;
    const { lat, lng } = v.location;
    const url = Platform.OS === 'ios' ? `http://maps.apple.com/?daddr=${lat},${lng}` : `google.navigation:q=${lat},${lng}`;
    Linking.openURL(url).catch(() => Linking.openURL(`https://www.google.com/maps/dir/?api=1&destination=${lat},${lng}`));
  }

  const d = data;
  const onDuty = d?.shift?.status === 'on_duty';
  const ended = !!d?.shift && !onDuty;
  const first = (user?.name ?? '').split(' ')[0];

  return (
    <Page
      title={`${greeting()}${first ? ', ' + first : ''}`}
      subtitle={d ? `${day(d.date)}${d.territories.length ? ' · ' + d.territories.join(', ') : ''}` : undefined}
      right={<IconBtn icon="calendar" label="Visit history" onPress={() => navigation.navigate('VisitHistory')} />}
      refreshing={refreshing}
      onRefresh={() => reload(true)}
    >
      {!d ? (
        <Loading error={error} onRetry={() => reload()} />
      ) : (
        <>
          {d.field && !d.consented ? (
            <Card style={{ borderColor: pa.beaconLine, backgroundColor: pa.beaconWash }}>
              <View style={{ flexDirection: 'row', gap: 10, marginBottom: 8 }}>
                <Feather name="map-pin" size={18} color="#8A6100" />
                <Text style={[k.strong, { flex: 1 }]}>Location during work hours</Text>
              </View>
              <Text style={k.body}>{d.notice}</Text>
              <Btn title="I understand and agree" onPress={consent} busy={busy === 'consent'} style={{ marginTop: 12 }} />
            </Card>
          ) : null}

          {d.field && d.consented ? (
            <PaHero style={{ marginBottom: 12 }}>
              <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' }}>
                <View>
                  <Text style={s.heroLabel}>{onDuty ? 'On duty' : ended ? 'Day ended' : 'Not started'}</Text>
                  <Text style={s.heroBig}>
                    {d.shift?.started_at ? hhmm(d.shift.started_at) : '--:--'}
                    {d.shift?.ended_at ? ` – ${hhmm(d.shift.ended_at)}` : ''}
                  </Text>
                  <Text style={s.heroSub}>{d.shift ? `${minutesLabel(d.shift.minutes)} on duty` : 'Start your day when you begin work'}</Text>
                </View>
                <View style={[s.heroIcon, { backgroundColor: onDuty ? 'rgba(18,128,92,0.25)' : 'rgba(255,255,255,0.1)' }]}>
                  <Feather name={onDuty ? 'activity' : ended ? 'moon' : 'sun'} size={22} color="#fff" />
                </View>
              </View>
              {!d.shift ? (
                <>
                  <Field value={plan} onChangeText={setPlan} placeholder="Today's plan (optional)" style={s.heroInput} placeholderTextColor="rgba(255,255,255,0.55)" />
                  <Btn title="Start my day" icon="play" onPress={startDay} busy={busy === 'start'} />
                </>
              ) : onDuty ? (
                <Btn title="End my day" icon="square" tone="ghost" onPress={() => setEndOpen(true)} style={{ marginTop: 12 }} />
              ) : null}
            </PaHero>
          ) : null}

          {d.daily_report && d.daily_report.status !== 'submitted' && d.daily_report.status !== 'reviewed' ? (
            <Card onPress={() => navigation.navigate('Team', { screen: 'TeamHome', params: { tab: 'report' } })} style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}>
              <View style={[s.dot, { backgroundColor: d.daily_report.late ? pa.signalWash : pa.beaconWash }]}>
                <Feather name="file-text" size={16} color={d.daily_report.late ? pa.signal : '#8A6100'} />
              </View>
              <View style={{ flex: 1 }}>
                <Text style={k.strong}>{d.daily_report.late ? 'Daily report is late' : 'Daily report'}</Text>
                <Text style={k.small}>Due by {d.daily_report.due} · {d.daily_report.status === 'draft' ? 'draft saved' : 'not started'}</Text>
              </View>
              <Feather name="chevron-right" size={18} color={pa.muted2} />
            </Card>
          ) : null}

          {d.on_site ? (
            <Section title="On site now">
              <VisitCard v={d.on_site} busy={busy} live onCheckOut={() => setOut(d.on_site)} onDirections={directions} />
            </Section>
          ) : null}

          <Section title={`Today · ${d.today.length}`} right={<Text style={k.link} onPress={() => navigation.navigate('PlanVisit')}>+ Plan a visit</Text>}>
            {d.today.length ? (
              d.today.map((v) => (
                <VisitCard key={v.id} v={v} busy={busy} onCheckIn={d.on_site ? undefined : () => checkIn(v)} onCancel={() => cancelVisit(v)} onDirections={directions} />
              ))
            ) : (
              <Empty icon="map" text="No visits planned for today. Plan one to check in on site." />
            )}
          </Section>

          {d.missed.length ? (
            <Section title={`Missed · ${d.missed.length}`}>
              {d.missed.map((v) => (
                <VisitCard key={v.id} v={v} busy={busy} onCheckIn={d.on_site ? undefined : () => checkIn(v)} onCancel={() => cancelVisit(v)} onDirections={directions} />
              ))}
            </Section>
          ) : null}

          {d.done.length ? (
            <Section title={`Done today · ${d.done.length}`}>
              {d.done.map((v) => (
                <VisitCard key={v.id} v={v} busy={busy} onClaim={d.transport && !v.claimed ? () => setClaim(v) : undefined} />
              ))}
            </Section>
          ) : null}

          {d.upcoming.length ? (
            <Section title="Next 7 days">
              <Card style={{ paddingVertical: 4 }}>
                {d.upcoming.map((v, i) => (
                  <View key={v.id} style={[s.upRow, i === d.upcoming.length - 1 && { borderBottomWidth: 0 }]}>
                    <Text style={s.upWhen}>{when(v.planned_at)}</Text>
                    <Text style={s.upPlace} numberOfLines={1}>{v.place}</Text>
                  </View>
                ))}
              </Card>
            </Section>
          ) : null}
        </>
      )}

      <Sheet
        visible={endOpen}
        title="End my day"
        onClose={() => setEndOpen(false)}
        footer={<Btn title="End my day" onPress={endDay} busy={busy === 'end'} />}
      >
        <Text style={[k.muted, { marginBottom: 12 }]}>Your location is recorded with the check-out, the same as on the website.</Text>
        <Field label="Note (optional)" value={endNote} onChangeText={setEndNote} multiline placeholder="Anything your manager should know" />
      </Sheet>

      {out ? <CheckOutSheet visit={out} outcomes={d?.outcomes ?? {}} onClose={() => setOut(null)} onDone={() => { setOut(null); reload(); }} /> : null}
      {claim && d ? <TransportSheet visit={claim} data={d} onClose={() => setClaim(null)} onDone={() => { setClaim(null); reload(); }} /> : null}
    </Page>
  );
}

export function VisitCard({
  v, busy, live, onCheckIn, onCheckOut, onCancel, onClaim, onDirections,
}: {
  v: Visit; busy: string | null; live?: boolean;
  onCheckIn?: () => void; onCheckOut?: () => void; onCancel?: () => void; onClaim?: () => void; onDirections?: (v: Visit) => void;
}) {
  const tone = v.status === 'completed' ? 'go' : v.status === 'missed' ? 'stop' : v.status === 'in_progress' ? 'info' : 'wait';
  return (
    <Card style={live ? { borderColor: pa.info, borderWidth: 1.5 } : undefined}>
      <View style={{ flexDirection: 'row', gap: 10, alignItems: 'flex-start' }}>
        <View style={{ flex: 1 }}>
          <Text style={k.strong} numberOfLines={1}>{v.place}</Text>
          <Text style={k.small} numberOfLines={1}>
            {v.kind_label}{v.purpose ? ' · ' + v.purpose : ''}{v.planned_at ? ' · ' + (live || v.status === 'completed' ? '' : when(v.planned_at)) : ''}
          </Text>
        </View>
        <Pill text={v.status_label} tone={tone} />
      </View>
      {v.checked_in_at ? (
        <View style={s.meta}>
          <Feather name="log-in" size={13} color={pa.muted} />
          <Text style={k.small}>
            In {hhmm(v.checked_in_at)}{v.checked_out_at ? ` · out ${hhmm(v.checked_out_at)}` : ''}
            {v.minutes_on_site ? ` · ${v.minutes_on_site} min` : ''}
            {v.distance_m !== null ? ` · ${v.distance_m} m from address` : ''}
          </Text>
        </View>
      ) : null}
      {v.off_site ? (
        <View style={s.meta}>
          <Feather name="alert-triangle" size={13} color={pa.signal} />
          <Text style={[k.small, { color: pa.signal }]}>Checked in away from the saved address</Text>
        </View>
      ) : null}
      {v.outcome_label ? <Text style={[k.small, { marginTop: 6 }]}>Outcome: <Text style={{ fontFamily: paFonts.bold, color: pa.ink }}>{v.outcome_label}</Text>{v.next_step ? ` · Next: ${v.next_step}` : ''}</Text> : null}
      {v.claimed ? <Text style={[k.small, { marginTop: 6, color: pa.go }]}>✓ Transport claimed</Text> : null}

      {onCheckIn || onCheckOut || onCancel || onClaim || (onDirections && v.location) ? (
        <View style={s.actions}>
          {onCheckIn ? <Btn small title="Check in" icon="map-pin" onPress={onCheckIn} busy={busy === 'in' + v.id} /> : null}
          {onCheckOut ? <Btn small title="Check out" icon="log-out" tone="navy" onPress={onCheckOut} /> : null}
          {onClaim ? <Btn small title="Claim transport" icon="truck" tone="ghost" onPress={onClaim} /> : null}
          {onDirections && v.location ? <Btn small title="Directions" icon="navigation" tone="ghost" onPress={() => onDirections(v)} /> : null}
          {onCancel ? (
            <Pressable onPress={onCancel} hitSlop={8} style={{ marginLeft: 'auto', padding: 6 }}>
              <Text style={[k.small, { fontFamily: paFonts.semibold }]}>Cancel</Text>
            </Pressable>
          ) : null}
        </View>
      ) : null}
    </Card>
  );
}

function CheckOutSheet({ visit, outcomes, onClose, onDone }: { visit: Visit; outcomes: Record<string, string>; onClose: () => void; onDone: () => void }) {
  const { busy, run } = useAction();
  const [outcome, setOutcome] = useState<string | null>(null);
  const [notes, setNotes] = useState('');
  const [next, setNext] = useState('');

  async function save() {
    if (!outcome) {
      Alert.alert('Almost there', 'Pick how the visit went.');
      return;
    }
    const fix = await gpsFix();
    const r = await run('out', () => api.post(`/staff/visits/${visit.id}/check-out`, { outcome, notes: notes.trim() || undefined, next_step: next.trim() || undefined, lat: fix?.lat, lng: fix?.lng }), 'Checked out');
    if (r) onDone();
  }

  return (
    <Sheet visible title={`Check out · ${visit.place}`} onClose={onClose} footer={<Btn title="Check out" onPress={save} busy={busy === 'out'} />}>
      <Text style={k.label}>How did it go?</Text>
      <Chips value={outcome} options={Object.entries(outcomes).map(([key, label]) => ({ key, label }))} onChange={setOutcome} />
      <View style={{ height: 12 }} />
      <Field label="Notes" value={notes} onChangeText={setNotes} multiline placeholder="Who you met, what was discussed" />
      <Field label="Next step (optional)" value={next} onChangeText={setNext} placeholder="e.g. Send proposal on Friday" />
      {visit.can_follow_up ? <Text style={k.small}>The visit is added to the customer or lead timeline.</Text> : null}
    </Sheet>
  );
}

function TransportSheet({ visit, data, onClose, onDone }: { visit: Visit; data: TodayData; onClose: () => void; onDone: () => void }) {
  const { busy, run } = useAction();
  const cats = Object.entries(data.transport_categories).map(([key, label]) => ({ key, label }));
  const [cat, setCat] = useState<string | null>(cats[0]?.key ?? null);
  const [km, setKm] = useState('');
  const [amount, setAmount] = useState('');
  const [desc, setDesc] = useState('');
  const [file, setFile] = useState<{ uri: string; name: string; mimeType?: string | null } | null>(null);
  const isMileage = cat === 'mileage';
  const est = isMileage && Number(km) > 0 ? Number(km) * data.mileage_rate : null;

  async function pick() {
    const r = await DocumentPicker.getDocumentAsync({ type: ['image/*', 'application/pdf'], copyToCacheDirectory: true });
    if (!r.canceled && r.assets?.[0]) setFile({ uri: r.assets[0].uri, name: r.assets[0].name, mimeType: r.assets[0].mimeType });
  }

  async function save() {
    if (!cat) return;
    if (isMileage ? !(Number(km) > 0) : !(Number(amount) > 0)) {
      Alert.alert('Almost there', isMileage ? 'Enter the kilometres driven.' : 'Enter the amount paid.');
      return;
    }
    const form = new FormData();
    form.append('category', cat);
    if (isMileage) form.append('distance_km', km.replace(',', '.'));
    else form.append('amount', amount.replace(',', '.'));
    if (desc.trim()) form.append('description', desc.trim());
    if (file) form.append('receipt', { uri: file.uri, name: file.name, type: file.mimeType ?? 'application/octet-stream' } as any);
    const r = await run('claim', () => api.post(`/staff/visits/${visit.id}/transport`, form, { headers: { 'Content-Type': 'multipart/form-data' }, timeout: 60000 }), 'Transport claim');
    if (r) onDone();
  }

  return (
    <Sheet visible title="Claim transport" onClose={onClose} footer={<Btn title="Add to my claim" onPress={save} busy={busy === 'claim'} />}>
      <Text style={[k.muted, { marginBottom: 10 }]}>For your visit to {visit.place}.</Text>
      <Chips value={cat} options={cats} onChange={setCat} />
      <View style={{ height: 12 }} />
      {isMileage ? (
        <Field label="Kilometres driven" keyboardType="decimal-pad" value={km} onChangeText={setKm} placeholder="e.g. 24" hint={est ? `About ${money(est, 2)} at ${money(data.mileage_rate, 2)}/km` : `Paid at ${money(data.mileage_rate, 2)} per km`} />
      ) : (
        <Field label="Amount paid (R)" keyboardType="decimal-pad" value={amount} onChangeText={setAmount} placeholder="e.g. 85.00" />
      )}
      <Field label="Description (optional)" value={desc} onChangeText={setDesc} placeholder="e.g. Taxi from the office" />
      <Btn title={file ? file.name : 'Attach slip (photo or PDF)'} icon="paperclip" tone="ghost" onPress={pick} />
    </Sheet>
  );
}

const s = StyleSheet.create({
  heroLabel: { fontFamily: paFonts.bold, fontSize: 11, letterSpacing: 1, textTransform: 'uppercase', color: 'rgba(255,255,255,0.7)' },
  heroBig: { fontFamily: paFonts.black, fontSize: 30, color: '#fff', marginTop: 2, fontVariant: ['tabular-nums'] },
  heroSub: { fontFamily: paFonts.medium, fontSize: 13, color: 'rgba(255,255,255,0.75)', marginTop: 2 },
  heroIcon: { width: 48, height: 48, borderRadius: 24, alignItems: 'center', justifyContent: 'center' },
  heroInput: { marginTop: 14, backgroundColor: 'rgba(255,255,255,0.1)', borderColor: 'rgba(255,255,255,0.2)', color: '#fff' },
  dot: { width: 36, height: 36, borderRadius: 18, alignItems: 'center', justifyContent: 'center' },
  meta: { flexDirection: 'row', alignItems: 'center', gap: 6, marginTop: 8 },
  actions: { flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', gap: 8, marginTop: 12 },
  upRow: { flexDirection: 'row', gap: 12, paddingVertical: 10, borderBottomWidth: StyleSheet.hairlineWidth, borderBottomColor: pa.line },
  upWhen: { width: 120, fontFamily: paFonts.semibold, fontSize: 12, color: pa.muted },
  upPlace: { flex: 1, fontFamily: paFonts.semibold, fontSize: 13, color: pa.ink },
});
