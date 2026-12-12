import React, { useState } from 'react';
import { Alert, Linking, RefreshControl, ScrollView, Switch, Text, View } from 'react-native';
import { api } from '../api/client';
import { useAuth } from '../context/AuthContext';
import { pa } from '../theme';
import { Btn, Card, Chips, Empty, Field, k, Loading, Pill, Row, Section, Segmented, Sheet, ago, day, openSigned, useAction, useLoad } from './sales/kit';

type Consent = { purpose: string; label: string; granted: boolean; granted_at: string | null; version: string | null; current_version: string | null; required: boolean; optional: boolean; document_url: string | null };
type Dsr = { id: number; type: string; status: string; details: string | null; created_at: string; due_at: string | null; completed_at: string | null; export_available: boolean; export_expires_at: string | null; download_url: string | null };
type Access = { when: string; who: string; role: string; what: string; action: string };

const TYPES: Record<string, string> = { access: 'A copy of my data', correction: 'Correct my data', deletion: 'Delete my account and data', objection: 'Object to how my data is used' };
const STATUS: Record<string, string> = { received: 'Received', in_progress: 'In progress', completed: 'Completed', rejected: 'Rejected' };

/** POPIA: my consents, data requests (copy / correct / delete) and who opened my health record. */
export default function PrivacyScreen() {
  const { user } = useAuth();
  const patient = user?.role === 'patient';
  const [tab, setTab] = useState<'consents' | 'requests' | 'log'>('consents');

  return (
    <View style={{ flex: 1, backgroundColor: pa.paper }}>
      <Segmented
        style={{ margin: 16, marginBottom: 4 }}
        value={tab}
        onChange={setTab}
        options={[{ key: 'consents', label: 'Consents' }, { key: 'requests', label: 'My data' }, ...(patient ? [{ key: 'log' as const, label: 'Who looked' }] : [])]}
      />
      {tab === 'consents' ? <Consents /> : tab === 'requests' ? <Requests /> : <AccessLog />}
    </View>
  );
}

function Consents() {
  const { data, setData, error, refreshing, reload } = useLoad<{ data: Consent[] }>('/privacy/consents');
  const { busy, run } = useAction();

  async function toggle(c: Consent, on: boolean) {
    const r = await run<{ data: Consent[] }>(c.purpose, () => api.post('/privacy/consents', on ? { grant: [c.purpose] } : { withdraw: [c.purpose] }));
    if (r) setData(r);
  }

  return (
    <ScrollView contentContainerStyle={{ padding: 16, paddingBottom: 40 }} refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => reload(true)} tintColor={pa.signal} />}>
      {!data ? (
        <Loading error={error} onRetry={() => reload()} />
      ) : (
        <>
          <Text style={[k.muted, { marginBottom: 12 }]}>You can switch optional permissions on or off at any time. Required ones are needed to use Prompt Aid.</Text>
          <Card style={{ paddingVertical: 4 }}>
            {data.data.map((c) => (
              <Row
                key={c.purpose}
                title={c.label}
                sub={c.granted ? `Agreed ${day(c.granted_at)}${c.version && c.current_version && c.version !== c.current_version ? ' · a newer version is available' : ''}` : c.required ? 'Required — not on record yet' : 'Off'}
                onPress={c.document_url ? () => Linking.openURL(c.document_url!) : undefined}
                right={
                  c.optional ? (
                    <Switch value={c.granted} disabled={busy === c.purpose} onValueChange={(v) => toggle(c, v)} trackColor={{ true: pa.go, false: pa.line }} thumbColor="#fff" />
                  ) : c.granted ? (
                    <Pill text="Agreed" tone="go" />
                  ) : (
                    <Btn small title="Agree" onPress={() => toggle(c, true)} busy={busy === c.purpose} />
                  )
                }
              />
            ))}
          </Card>
        </>
      )}
    </ScrollView>
  );
}

function Requests() {
  const { data, error, refreshing, reload } = useLoad<{ data: Dsr[] }>('/privacy/requests');
  const { busy, run } = useAction();
  const [open, setOpen] = useState(false);
  const [type, setType] = useState<string>('access');
  const [details, setDetails] = useState('');

  async function send() {
    if ((type === 'correction' || type === 'objection') && !details.trim()) return Alert.alert('Almost there', 'Tell us what should change.');
    const go = async () => {
      const r = await run('send', () => api.post('/privacy/requests', { type, details: details.trim() || undefined }));
      if (r) {
        setOpen(false);
        setDetails('');
        Alert.alert('Request received', 'We will respond within 30 days, as POPIA requires. You can follow it here.');
        reload();
      }
    };
    if (type === 'deletion') {
      Alert.alert('Delete your account?', 'We will remove your data except what the law says we must keep (for example medical and tax records). This cannot be undone.', [
        { text: 'Cancel', style: 'cancel' },
        { text: 'Send request', style: 'destructive', onPress: go },
      ]);
    } else go();
  }

  return (
    <ScrollView contentContainerStyle={{ padding: 16, paddingBottom: 40 }} refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => reload(true)} tintColor={pa.signal} />}>
      <Btn title="Make a request" icon="file-plus" onPress={() => setOpen(true)} />
      <Section title="My requests">
        {!data ? (
          <Loading error={error} onRetry={() => reload()} />
        ) : data.data.length ? (
          data.data.map((r) => (
            <Card key={r.id}>
              <View style={{ flexDirection: 'row', gap: 8 }}>
                <View style={{ flex: 1 }}>
                  <Text style={k.strong}>{TYPES[r.type] ?? r.type}</Text>
                  <Text style={k.small}>Sent {day(r.created_at)}{r.due_at && r.status !== 'completed' ? ` · answer due by ${day(r.due_at)}` : ''}</Text>
                </View>
                <Pill text={STATUS[r.status] ?? r.status} tone={r.status === 'completed' ? 'go' : r.status === 'rejected' ? 'stop' : 'wait'} />
              </View>
              {r.details ? <Text style={[k.body, { marginTop: 6 }]}>{r.details}</Text> : null}
              {r.export_available ? (
                <Btn small title="Download my data" icon="download" tone="go" onPress={() => openSigned(`/privacy/requests/${r.id}/link`)} style={{ marginTop: 10, alignSelf: 'flex-start' }} />
              ) : null}
              {r.export_available && r.export_expires_at ? <Text style={[k.small, { marginTop: 4 }]}>Available until {day(r.export_expires_at)}.</Text> : null}
            </Card>
          ))
        ) : (
          <Empty icon="shield" text="No requests yet." />
        )}
      </Section>
      <Sheet visible={open} title="Request about my data" onClose={() => setOpen(false)} footer={<Btn title="Send request" tone={type === 'deletion' ? 'danger' : 'primary'} onPress={send} busy={busy === 'send'} />}>
        <Chips value={type} options={Object.entries(TYPES).map(([key, label]) => ({ key, label }))} onChange={setType} />
        <View style={{ height: 12 }} />
        <Field label={type === 'correction' ? 'What should we correct?' : type === 'objection' ? 'What do you object to?' : 'Anything to add (optional)'} value={details} onChangeText={setDetails} multiline />
      </Sheet>
    </ScrollView>
  );
}

function AccessLog() {
  const { data, error, refreshing, reload } = useLoad<{ data: Access[] }>('/privacy/access-log');
  return (
    <ScrollView contentContainerStyle={{ padding: 16, paddingBottom: 40 }} refreshControl={<RefreshControl refreshing={refreshing} onRefresh={() => reload(true)} tintColor={pa.signal} />}>
      <Text style={[k.muted, { marginBottom: 12 }]}>Every time a doctor, nurse or staff member opens your health record it is logged here.</Text>
      {!data ? (
        <Loading error={error} onRetry={() => reload()} />
      ) : data.data.length ? (
        <Card style={{ paddingVertical: 4 }}>
          {data.data.map((a, i) => <Row key={i} icon="eye" title={`${a.who} · ${a.role}`} sub={`${a.what} · ${ago(a.when)}`} />)}
        </Card>
      ) : (
        <Empty icon="eye-off" text="Nobody else has opened your record." />
      )}
    </ScrollView>
  );
}
