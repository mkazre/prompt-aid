import React, { useState } from 'react';
import { Alert, KeyboardAvoidingView, Platform, ScrollView, Text, View } from 'react-native';
import axios from 'axios';
import { api, apiErrorMessage } from '../../api/client';
import { pa } from '../../theme';
import { Btn, Chips, Field, k, Loading, Section, useLoad } from './kit';
import type { LeadRow } from './LeadsScreen';

type Meta = {
  can_manage: boolean; statuses: { id: number; name: string }[]; sources: { id: number; name: string }[];
  segments: Record<string, string>; provinces: Record<string, string>;
};

/** Add or edit a lead (CRM managers). Warns about possible duplicates like the website does. */
export default function LeadFormScreen({ navigation, route }: any) {
  const lead: (LeadRow & { description?: string | null }) | undefined = route.params?.lead;
  const { data: meta, error } = useLoad<Meta>('/staff/leads/meta');
  const [busy, setBusy] = useState(false);
  const [f, setF] = useState<Record<string, string>>(() => ({
    name: lead?.name ?? '', company: lead?.company ?? '', title: lead?.title ?? '', email: lead?.email ?? '', phone: lead?.phone ?? '',
    website: lead?.website ?? '', city: lead?.city ?? '', province: lead?.province ?? '', segment: lead?.segment ?? '',
    value: lead?.value ? String(lead.value) : '', description: lead?.description ?? '',
  }));
  const [sourceId, setSourceId] = useState<number | null>(null);
  const [consent, setConsent] = useState(false);
  const set = (key: string) => (v: string) => setF((x) => ({ ...x, [key]: v }));

  async function save(force = false) {
    if (!f.name.trim()) return Alert.alert('Almost there', 'Enter the contact person’s name.');
    if (!f.email.trim() && !f.phone.trim()) return Alert.alert('Almost there', 'Add an email address or a phone number.');
    const body: Record<string, unknown> = {};
    Object.entries(f).forEach(([key, v]) => (body[key] = v.trim() === '' ? null : key === 'value' ? Number(v.replace(/[^\d.]/g, '')) : v.trim()));
    if (!lead) {
      body.source_id = sourceId;
      body.consent = consent;
      body.force = force;
    }
    setBusy(true);
    try {
      const { data } = lead ? await api.put(`/staff/leads/${lead.id}`, body) : await api.post('/staff/leads', body);
      if (lead) navigation.goBack();
      else navigation.replace('LeadDetail', { id: data.lead.id });
    } catch (e) {
      if (axios.isAxiosError(e) && e.response?.status === 409) {
        const d: string[] = e.response.data?.duplicates ?? [];
        Alert.alert('This may already be in the system', d.join('\n') + '\n\nAdd it anyway?', [
          { text: 'Go back', style: 'cancel' },
          { text: 'Add anyway', onPress: () => save(true) },
        ]);
      } else {
        Alert.alert('Not saved', apiErrorMessage(e, 'Please check the details and try again.'));
      }
    } finally {
      setBusy(false);
    }
  }

  if (!meta) return <View style={{ flex: 1, backgroundColor: pa.paper }}><Loading error={error} /></View>;

  return (
    <KeyboardAvoidingView style={{ flex: 1, backgroundColor: pa.paper }} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
      <ScrollView contentContainerStyle={{ padding: 16, paddingBottom: 40 }} keyboardShouldPersistTaps="handled">
        <Section title="Business">
          <Field label="Company / practice" value={f.company} onChangeText={set('company')} placeholder="e.g. Rosebank Family Practice" />
          <Text style={k.label}>Type</Text>
          <Chips value={f.segment || null} options={Object.entries(meta.segments).map(([key, label]) => ({ key, label }))} onChange={(x) => set('segment')(x === f.segment ? '' : x)} />
        </Section>
        <Section title="Contact person">
          <Field label="Name" value={f.name} onChangeText={set('name')} />
          <Field label="Job title (optional)" value={f.title} onChangeText={set('title')} />
          <Field label="Phone" keyboardType="phone-pad" value={f.phone} onChangeText={set('phone')} />
          <Field label="Email" keyboardType="email-address" autoCapitalize="none" value={f.email} onChangeText={set('email')} />
          <Field label="Website (optional)" autoCapitalize="none" value={f.website} onChangeText={set('website')} />
        </Section>
        <Section title="Where">
          <Field label="Town / city" value={f.city} onChangeText={set('city')} />
          <Chips value={f.province || null} options={Object.entries(meta.provinces).map(([key, label]) => ({ key, label }))} onChange={(x) => set('province')(x === f.province ? '' : x)} />
        </Section>
        <Section title="Opportunity">
          <Field label="Estimated value per year (R, optional)" keyboardType="numeric" value={f.value} onChangeText={set('value')} />
          <Field label="Notes (optional)" value={f.description} onChangeText={set('description')} multiline />
          {!lead && meta.sources.length ? (
            <>
              <Text style={k.label}>Source</Text>
              <Chips value={sourceId} options={meta.sources.map((x) => ({ key: x.id, label: x.name }))} onChange={(x) => setSourceId(x === sourceId ? null : x)} />
            </>
          ) : null}
        </Section>
        {!lead ? (
          <View style={{ marginTop: 16 }}>
            <Chips
              value={consent ? 'y' : 'n'}
              onChange={(x) => setConsent(x === 'y')}
              options={[{ key: 'y', label: '✓ They agreed we may contact them' }, { key: 'n', label: 'Not confirmed' }]}
            />
            <Text style={[k.small, { marginTop: 6 }]}>POPIA: record whether the business agreed to be contacted.</Text>
          </View>
        ) : null}
        <Btn title={lead ? 'Save changes' : 'Add lead'} onPress={() => save(false)} busy={busy} style={{ marginTop: 22 }} />
      </ScrollView>
    </KeyboardAvoidingView>
  );
}
