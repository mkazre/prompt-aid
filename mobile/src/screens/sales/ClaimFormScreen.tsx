import React, { useState } from 'react';
import { Alert, KeyboardAvoidingView, Platform, Pressable, ScrollView, Text, View } from 'react-native';
import { Feather } from '@expo/vector-icons';
import * as DocumentPicker from 'expo-document-picker';
import * as ImagePicker from 'expo-image-picker';
import { api, apiErrorMessage } from '../../api/client';
import { pa } from '../../theme';
import { Btn, Card, Chips, Field, k, Section, WhenPicker, money, ymd } from './kit';

type Slip = { uri: string; name: string; mimeType?: string | null };
type Line = { date: string; category: string; description: string; amount: string; km: string; receipt: Slip | null };

/** New expense claim with one or more lines and slips (photo or PDF). Save as draft or submit. */
export default function ClaimFormScreen({ navigation, route }: any) {
  const categories: Record<string, string> = route.params?.categories ?? {};
  const rate: number = route.params?.mileage_rate ?? 4.84;
  const receiptOver: number = route.params?.receipt_over ?? 0;
  const first = Object.keys(categories)[0] ?? 'other';
  const blank = (): Line => ({ date: ymd(new Date()), category: first, description: '', amount: '', km: '', receipt: null });
  const [title, setTitle] = useState('');
  const [lines, setLines] = useState<Line[]>([blank()]);
  const [busy, setBusy] = useState<null | 'draft' | 'submit'>(null);

  const upd = (i: number, patch: Partial<Line>) => setLines((ls) => ls.map((l, j) => (j === i ? { ...l, ...patch } : l)));
  const amountOf = (l: Line) => (l.category === 'mileage' ? Number(l.km.replace(',', '.')) * rate : Number(l.amount.replace(',', '.'))) || 0;
  const total = lines.reduce((t, l) => t + amountOf(l), 0);

  async function slip(i: number, camera: boolean) {
    if (camera) {
      const perm = await ImagePicker.requestCameraPermissionsAsync();
      if (!perm.granted) return Alert.alert('Camera permission needed', 'Allow the camera to photograph your slip.');
      const r = await ImagePicker.launchCameraAsync({ quality: 0.7 });
      if (!r.canceled && r.assets?.[0]) upd(i, { receipt: { uri: r.assets[0].uri, name: r.assets[0].fileName ?? `slip-${Date.now()}.jpg`, mimeType: r.assets[0].mimeType ?? 'image/jpeg' } });
      return;
    }
    const r = await DocumentPicker.getDocumentAsync({ type: ['image/*', 'application/pdf'], copyToCacheDirectory: true });
    if (!r.canceled && r.assets?.[0]) upd(i, { receipt: { uri: r.assets[0].uri, name: r.assets[0].name, mimeType: r.assets[0].mimeType } });
  }

  async function save(submit: boolean) {
    if (!title.trim()) return Alert.alert('Almost there', 'Give the claim a short title, e.g. “Client visits — week 2”.');
    for (const [i, l] of lines.entries()) {
      if (!(amountOf(l) > 0)) return Alert.alert('Almost there', `Line ${i + 1}: enter ${l.category === 'mileage' ? 'the kilometres' : 'the amount'}.`);
      if (submit && receiptOver > 0 && l.category !== 'mileage' && amountOf(l) > receiptOver && !l.receipt) {
        return Alert.alert('Slip needed', `Line ${i + 1}: a slip is required for amounts over ${money(receiptOver, 2)}.`);
      }
    }
    const form = new FormData();
    form.append('title', title.trim());
    form.append('submit', submit ? '1' : '0');
    lines.forEach((l, i) => {
      form.append(`lines[${i}][date]`, l.date);
      form.append(`lines[${i}][category]`, l.category);
      if (l.description.trim()) form.append(`lines[${i}][description]`, l.description.trim());
      if (l.category === 'mileage') form.append(`lines[${i}][distance_km]`, l.km.replace(',', '.'));
      else form.append(`lines[${i}][amount]`, l.amount.replace(',', '.'));
      if (l.receipt) form.append(`lines[${i}][receipt]`, { uri: l.receipt.uri, name: l.receipt.name, type: l.receipt.mimeType ?? 'application/octet-stream' } as any);
    });
    setBusy(submit ? 'submit' : 'draft');
    try {
      const { data } = await api.post('/staff/claims', form, { headers: { 'Content-Type': 'multipart/form-data' }, timeout: 120000 });
      Alert.alert('Expense claim', data.message);
      navigation.goBack();
    } catch (e) {
      Alert.alert('Not saved', apiErrorMessage(e));
    } finally {
      setBusy(null);
    }
  }

  return (
    <KeyboardAvoidingView style={{ flex: 1, backgroundColor: pa.paper }} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
      <ScrollView contentContainerStyle={{ padding: 16, paddingBottom: 40 }} keyboardShouldPersistTaps="handled">
        <Field label="Claim title" value={title} onChangeText={setTitle} placeholder="e.g. Client visits — week 2" />
        {lines.map((l, i) => (
          <Section key={i} title={`Line ${i + 1}`} right={lines.length > 1 ? <Text style={k.link} onPress={() => setLines((ls) => ls.filter((_, j) => j !== i))}>Remove</Text> : undefined}>
            <Card>
              <Text style={k.label}>Date</Text>
              <WhenPicker value={l.date} onChange={(x) => upd(i, { date: x })} time={false} days={1} past={30} />
              <Text style={[k.label, { marginTop: 12 }]}>Category</Text>
              <Chips wrap={false} value={l.category} options={Object.entries(categories).map(([key, label]) => ({ key, label }))} onChange={(x) => upd(i, { category: x })} />
              <View style={{ height: 12 }} />
              {l.category === 'mileage' ? (
                <Field label="Kilometres" keyboardType="decimal-pad" value={l.km} onChangeText={(x) => upd(i, { km: x })} hint={`${money(rate, 2)}/km${amountOf(l) ? ' = ' + money(amountOf(l), 2) : ''}`} />
              ) : (
                <Field label="Amount (R)" keyboardType="decimal-pad" value={l.amount} onChangeText={(x) => upd(i, { amount: x })} />
              )}
              <Field label="Description (optional)" value={l.description} onChangeText={(x) => upd(i, { description: x })} />
              {l.receipt ? (
                <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
                  <Feather name="paperclip" size={14} color={pa.go} />
                  <Text style={[k.small, { flex: 1, color: pa.ink }]} numberOfLines={1}>{l.receipt.name}</Text>
                  <Pressable onPress={() => upd(i, { receipt: null })} hitSlop={8}><Feather name="x" size={16} color={pa.muted} /></Pressable>
                </View>
              ) : (
                <View style={{ flexDirection: 'row', gap: 8 }}>
                  <Btn small title="Photo of slip" icon="camera" tone="ghost" onPress={() => slip(i, true)} />
                  <Btn small title="File" icon="paperclip" tone="ghost" onPress={() => slip(i, false)} />
                </View>
              )}
            </Card>
          </Section>
        ))}
        {lines.length < 20 ? <Text style={[k.link, { marginTop: 10 }]} onPress={() => setLines((ls) => [...ls, blank()])}>+ Add another line</Text> : null}

        <Card style={{ marginTop: 18, flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}>
          <Text style={k.strong}>Total</Text>
          <Text style={[k.strong, { fontSize: 18 }]}>{money(total, 2)}</Text>
        </Card>
        <View style={{ flexDirection: 'row', gap: 10, marginTop: 6 }}>
          <Btn title="Save draft" tone="ghost" onPress={() => save(false)} busy={busy === 'draft'} disabled={!!busy} style={{ flex: 1 }} />
          <Btn title="Submit" icon="send" onPress={() => save(true)} busy={busy === 'submit'} disabled={!!busy} style={{ flex: 1.4 }} />
        </View>
      </ScrollView>
    </KeyboardAvoidingView>
  );
}
