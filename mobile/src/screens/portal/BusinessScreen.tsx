import React, { useState } from 'react';
import { Alert, Linking, RefreshControl, ScrollView, StyleSheet, Text, View } from 'react-native';
import * as DocumentPicker from 'expo-document-picker';
import { api } from '../../api/client';
import { PaHero } from '../../components/pa';
import { pa, paFonts } from '../../theme';
import { Bar, Btn, Card, Chips, Empty, Field, k, Loading, Pill, Row, Section, Segmented, Sheet, Stat, money, openSigned, useAction, useLoad } from '../sales/kit';

type Overview = {
  customer: { id: number; name: string };
  businesses: { id: number; name: string }[];
  sees_finance: boolean;
  owner: { name: string; email: string | null; phone: string | null } | null;
  stats: {
    proposals_waiting: number; contracts_waiting: number; contracts_active: number; balance: number | null; overdue: number | null;
    projects_open: number; tickets_open: number; tickets_waiting: number; credentials: { score: number; required: number; ok: number };
  };
};
type Docs = {
  proposals: { id: number; number: string; subject: string; date: string; valid_until: string | null; total: number; status: string; status_label: string; waiting: boolean; url: string }[];
  contracts: { id: number; number: string; subject: string; value: number | null; start: string | null; end: string | null; state: string; state_label: string; waiting: boolean; url: string }[];
};
type Invoices = { balance: number; pay_info: string | null; data: { id: number; number: string; date: string; due_date: string | null; total: number; balance: number; status: string; overdue: boolean }[] };
type Projects = { data: { id: number; number: string; name: string; status: string; start: string | null; due: string | null; progress: number; milestones: { name: string; due: string | null; done: boolean }[] }[] };
type Creds = {
  score: number; required: number; ok: number;
  needed: { type: string; label: string; state: string; state_label: string }[];
  items: { id: number; type: string; holder: string | null; number: string | null; expires_on: string | null; state: string; state_label: string; note: string | null }[];
  types: Record<string, string>;
};

type Tab = 'home' | 'docs' | 'invoices' | 'projects' | 'creds';
const credTone = (st: string) => (st === 'valid' || st === 'no_expiry' || st === 'ok' ? 'go' : st === 'expiring' || st === 'pending' ? 'wait' : st === 'missing' || st === 'expired' || st === 'rejected' ? 'stop' : 'muted');

/** Business customer portal (/account/business on the website). */
export default function BusinessScreen() {
  const [c, setC] = useState<number | null>(null);
  const params = c ? { c } : undefined;
  const ov = useLoad<Overview>('/business', params);
  const [tab, setTab] = useState<Tab>('home');
  const finance = !!ov.data?.sees_finance;

  const tabs: { key: Tab; label: string }[] = [
    { key: 'home', label: 'Overview' },
    { key: 'docs', label: 'Documents' },
    ...(finance ? [{ key: 'invoices' as Tab, label: 'Invoices' }] : []),
    { key: 'projects', label: 'Projects' },
    { key: 'creds', label: 'Registrations' },
  ];

  return (
    <View style={{ flex: 1, backgroundColor: pa.paper }}>
      <ScrollView horizontal showsHorizontalScrollIndicator={false} style={{ flexGrow: 0 }} contentContainerStyle={{ paddingHorizontal: 16, paddingTop: 14, paddingBottom: 4 }}>
        <Segmented value={tab} onChange={setTab} options={tabs} style={{ minWidth: 520 }} />
      </ScrollView>
      {!ov.data ? (
        <Loading error={ov.error} onRetry={() => ov.reload()} />
      ) : tab === 'home' ? (
        <ScrollView contentContainerStyle={{ padding: 16, paddingBottom: 40 }} refreshControl={<RefreshControl refreshing={ov.refreshing} onRefresh={() => ov.reload(true)} tintColor={pa.signal} />}>
          {ov.data.businesses.length > 1 ? (
            <View style={{ marginBottom: 12 }}>
              <Chips wrap={false} value={ov.data.customer.id} options={ov.data.businesses.map((b) => ({ key: b.id, label: b.name }))} onChange={(x) => setC(x)} />
            </View>
          ) : null}
          <PaHero>
            <Text style={s.heroK}>Business account</Text>
            <Text style={s.heroName}>{ov.data.customer.name}</Text>
            {ov.data.owner ? <Text style={s.heroSub}>Your Prompt Aid contact: {ov.data.owner.name}</Text> : null}
            {ov.data.owner ? (
              <View style={{ flexDirection: 'row', gap: 8, marginTop: 12 }}>
                {ov.data.owner.phone ? <Btn small title="Call" icon="phone" tone="ghost" onPress={() => Linking.openURL(`tel:${ov.data!.owner!.phone}`)} /> : null}
                {ov.data.owner.email ? <Btn small title="Email" icon="mail" tone="ghost" onPress={() => Linking.openURL(`mailto:${ov.data!.owner!.email}`)} /> : null}
              </View>
            ) : null}
          </PaHero>
          <View style={s.grid}>
            <Stat label="To review" value={String(ov.data.stats.proposals_waiting + ov.data.stats.contracts_waiting)} sub="proposals & contracts" tone={ov.data.stats.proposals_waiting + ov.data.stats.contracts_waiting ? 'wait' : undefined} />
            <Stat label="Active contracts" value={String(ov.data.stats.contracts_active)} />
          </View>
          <View style={s.grid}>
            {finance ? <Stat label="Balance due" value={money(ov.data.stats.balance ?? 0, 2)} sub={ov.data.stats.overdue ? `${ov.data.stats.overdue} overdue` : 'Nothing overdue'} tone={ov.data.stats.overdue ? 'stop' : undefined} /> : null}
            <Stat label="Registrations" value={`${ov.data.stats.credentials.ok}/${ov.data.stats.credentials.required}`} sub={`${ov.data.stats.credentials.score}% complete`} tone={ov.data.stats.credentials.score >= 100 ? 'go' : 'wait'} />
          </View>
          <Card style={{ paddingVertical: 2, marginTop: 6 }}>
            <Row icon="file-text" title="Proposals & contracts" sub={ov.data.stats.proposals_waiting + ov.data.stats.contracts_waiting ? 'Waiting for your answer' : 'View and sign'} onPress={() => setTab('docs')} />
            {finance ? <Row icon="credit-card" title="Invoices & statement" onPress={() => setTab('invoices')} /> : null}
            <Row icon="layers" title="Projects" sub={`${ov.data.stats.projects_open} open`} onPress={() => setTab('projects')} />
            <Row icon="award" title="Registrations & licences" sub="Upload certificates" onPress={() => setTab('creds')} />
          </Card>
        </ScrollView>
      ) : tab === 'docs' ? (
        <DocsTab params={params} />
      ) : tab === 'invoices' ? (
        <InvoicesTab params={params} />
      ) : tab === 'projects' ? (
        <ProjectsTab params={params} />
      ) : (
        <CredsTab params={params} />
      )}
    </View>
  );
}

function List({ refreshing, onRefresh, children }: { refreshing: boolean; onRefresh: () => void; children: React.ReactNode }) {
  return (
    <ScrollView contentContainerStyle={{ padding: 16, paddingBottom: 40 }} refreshControl={<RefreshControl refreshing={refreshing} onRefresh={onRefresh} tintColor={pa.signal} />}>
      {children}
    </ScrollView>
  );
}

function DocsTab({ params }: { params?: Record<string, unknown> }) {
  const { data, error, refreshing, reload } = useLoad<Docs>('/business/documents', params);
  return (
    <List refreshing={refreshing} onRefresh={() => reload(true)}>
      {!data ? <Loading error={error} onRetry={() => reload()} /> : (
        <>
          <Section title="Proposals">
            {data.proposals.length ? data.proposals.map((p) => (
              <Card key={p.id} onPress={() => Linking.openURL(p.url)}>
                <View style={{ flexDirection: 'row', gap: 8 }}>
                  <View style={{ flex: 1 }}>
                    <Text style={k.strong} numberOfLines={1}>{p.subject}</Text>
                    <Text style={k.small}>{p.number} · {p.date}{p.valid_until ? ` · valid until ${p.valid_until}` : ''}</Text>
                  </View>
                  <Text style={k.strong}>{money(p.total, 2)}</Text>
                </View>
                <View style={{ flexDirection: 'row', gap: 6, marginTop: 8 }}>
                  <Pill text={p.status_label} tone={p.waiting ? 'wait' : p.status === 'accepted' ? 'go' : p.status === 'declined' ? 'stop' : 'muted'} />
                  {p.waiting ? <Text style={[k.link, { marginLeft: 'auto' }]}>Review & accept →</Text> : null}
                </View>
              </Card>
            )) : <Empty icon="file-text" text="No proposals." />}
          </Section>
          <Section title="Contracts">
            {data.contracts.length ? data.contracts.map((c) => (
              <Card key={c.id} onPress={() => Linking.openURL(c.url)}>
                <Text style={k.strong} numberOfLines={1}>{c.subject}</Text>
                <Text style={k.small}>{c.number}{c.start ? ` · ${c.start}` : ''}{c.end ? ` – ${c.end}` : ''}{c.value ? ` · ${money(c.value)}` : ''}</Text>
                <View style={{ flexDirection: 'row', gap: 6, marginTop: 8 }}>
                  <Pill text={c.state_label} tone={c.waiting ? 'wait' : c.state === 'active' ? 'go' : c.state === 'expired' || c.state === 'terminated' ? 'stop' : 'muted'} />
                  {c.waiting ? <Text style={[k.link, { marginLeft: 'auto' }]}>Review & sign →</Text> : null}
                </View>
              </Card>
            )) : <Empty icon="file" text="No contracts." />}
          </Section>
        </>
      )}
    </List>
  );
}

function InvoicesTab({ params }: { params?: Record<string, unknown> }) {
  const { data, error, refreshing, reload } = useLoad<Invoices>('/business/invoices', params);
  return (
    <List refreshing={refreshing} onRefresh={() => reload(true)}>
      {!data ? <Loading error={error} onRetry={() => reload()} /> : (
        <>
          <Card style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}>
            <View style={{ flex: 1 }}>
              <Text style={k.small}>Balance due</Text>
              <Text style={[k.strong, { fontSize: 22 }]}>{money(data.balance, 2)}</Text>
            </View>
            <Btn small title="Statement" icon="download" tone="ghost" onPress={() => openSigned('/business/statement-link', params)} />
          </Card>
          {data.pay_info ? <Text style={[k.small, { marginBottom: 10 }]}>{data.pay_info}</Text> : null}
          {data.data.length ? (
            <Card style={{ paddingVertical: 2 }}>
              {data.data.map((i) => (
                <Row
                  key={i.id}
                  icon="file-text"
                  title={`${i.number} · ${money(i.total, 2)}`}
                  sub={`${i.date}${i.due_date ? ` · due ${i.due_date}` : ''}${i.balance > 0 ? ` · ${money(i.balance, 2)} open` : ' · paid'}`}
                  right={i.overdue ? <Pill text="Overdue" tone="stop" /> : i.balance > 0 ? <Pill text="Open" tone="wait" /> : <Pill text="Paid" tone="go" />}
                  onPress={() => openSigned(`/business/invoices/${i.id}/link`, params)}
                />
              ))}
            </Card>
          ) : <Empty icon="credit-card" text="No invoices yet." />}
        </>
      )}
    </List>
  );
}

function ProjectsTab({ params }: { params?: Record<string, unknown> }) {
  const { data, error, refreshing, reload } = useLoad<Projects>('/business/projects', params);
  return (
    <List refreshing={refreshing} onRefresh={() => reload(true)}>
      {!data ? <Loading error={error} onRetry={() => reload()} /> : data.data.length ? data.data.map((p) => (
        <Card key={p.id}>
          <View style={{ flexDirection: 'row', gap: 8, marginBottom: 8 }}>
            <View style={{ flex: 1 }}>
              <Text style={k.strong}>{p.name}</Text>
              <Text style={k.small}>{p.number}{p.due ? ` · due ${p.due}` : ''}</Text>
            </View>
            <Pill text={p.status} tone={p.progress >= 100 ? 'go' : 'info'} />
          </View>
          <Bar pct={p.progress} color={pa.go} />
          <Text style={[k.small, { marginTop: 4 }]}>{p.progress}% done</Text>
          {p.milestones.map((m, i) => (
            <Text key={i} style={[k.small, { marginTop: 4, color: m.done ? pa.go : pa.inkSoft }]}>{m.done ? '✓' : '○'} {m.name}{m.due ? ` · ${m.due}` : ''}</Text>
          ))}
        </Card>
      )) : <Empty icon="layers" text="No projects yet." />}
    </List>
  );
}

function CredsTab({ params }: { params?: Record<string, unknown> }) {
  const { data, error, refreshing, reload } = useLoad<Creds>('/business/credentials', params);
  const [upload, setUpload] = useState<string | null>(null);
  return (
    <List refreshing={refreshing} onRefresh={() => reload(true)}>
      {!data ? <Loading error={error} onRetry={() => reload()} /> : (
        <>
          <Card>
            <View style={{ flexDirection: 'row', justifyContent: 'space-between', marginBottom: 6 }}>
              <Text style={k.strong}>Compliance</Text>
              <Text style={k.strong}>{data.score}%</Text>
            </View>
            <Bar pct={data.score} color={data.score >= 100 ? pa.go : '#E0A100'} />
            <Text style={[k.small, { marginTop: 6 }]}>{data.ok} of {data.required} required documents in order</Text>
          </Card>
          {data.needed.length ? (
            <Section title="Required">
              <Card style={{ paddingVertical: 2 }}>
                {data.needed.map((n) => (
                  <Row key={n.type} icon="award" title={n.label} right={<Pill text={n.state_label} tone={credTone(n.state)} />} onPress={n.state === 'valid' ? undefined : () => setUpload(n.type)} />
                ))}
              </Card>
            </Section>
          ) : null}
          <Section title="On file" right={<Text style={k.link} onPress={() => setUpload(Object.keys(data.types)[0] ?? null)}>+ Upload</Text>}>
            {data.items.length ? data.items.map((x) => (
              <Card key={x.id}>
                <View style={{ flexDirection: 'row', gap: 8 }}>
                  <View style={{ flex: 1 }}>
                    <Text style={k.strong}>{x.type}</Text>
                    <Text style={k.small}>{[x.holder, x.number, x.expires_on ? `expires ${x.expires_on}` : null].filter(Boolean).join(' · ')}</Text>
                  </View>
                  <Pill text={x.state_label} tone={credTone(x.state)} />
                </View>
                {x.note ? <Text style={[k.small, { marginTop: 6 }]}>{x.note}</Text> : null}
              </Card>
            )) : <Empty icon="award" text="Nothing uploaded yet." />}
          </Section>
        </>
      )}
      {upload && data ? <UploadSheet params={params} types={data.types} initial={upload} onClose={() => setUpload(null)} onDone={() => { setUpload(null); reload(); }} /> : null}
    </List>
  );
}

function UploadSheet({ params, types, initial, onClose, onDone }: { params?: Record<string, unknown>; types: Record<string, string>; initial: string; onClose: () => void; onDone: () => void }) {
  const { busy, run } = useAction();
  const [type, setType] = useState(initial);
  const [holder, setHolder] = useState('');
  const [number, setNumber] = useState('');
  const [hasExpiry, setHasExpiry] = useState(true);
  const [expires, setExpires] = useState('');
  const [file, setFile] = useState<{ uri: string; name: string; mimeType?: string | null } | null>(null);

  async function pick() {
    const r = await DocumentPicker.getDocumentAsync({ type: ['image/*', 'application/pdf'], copyToCacheDirectory: true });
    if (!r.canceled && r.assets?.[0]) setFile({ uri: r.assets[0].uri, name: r.assets[0].name, mimeType: r.assets[0].mimeType });
  }

  async function save() {
    if (!file) return Alert.alert('Almost there', 'Attach the certificate or letter (PDF or photo).');
    if (hasExpiry && expires && !/^\d{4}-\d{2}-\d{2}$/.test(expires)) return Alert.alert('Check the date', 'Write the expiry date like 2027-06-30.');
    const form = new FormData();
    form.append('type', type);
    if (params?.c) form.append('c', String(params.c));
    if (holder.trim()) form.append('holder', holder.trim());
    if (number.trim()) form.append('number', number.trim());
    if (hasExpiry && expires) form.append('expires_on', expires);
    form.append('file', { uri: file.uri, name: file.name, type: file.mimeType ?? 'application/octet-stream' } as any);
    const r = await run('up', () => api.post('/business/credentials', form, { headers: { 'Content-Type': 'multipart/form-data' }, timeout: 120000 }), 'Uploaded');
    if (r) onDone();
  }

  return (
    <Sheet visible title="Upload a document" onClose={onClose} footer={<Btn title="Upload" onPress={save} busy={busy === 'up'} />}>
      <Chips value={type} options={Object.entries(types).map(([key, label]) => ({ key, label }))} onChange={setType} />
      <View style={{ height: 12 }} />
      <Field label="Name on the document (optional)" value={holder} onChangeText={setHolder} />
      <Field label="Number (optional)" value={number} onChangeText={setNumber} autoCapitalize="characters" />
      <Chips value={hasExpiry ? 'y' : 'n'} options={[{ key: 'y', label: 'Has an expiry date' }, { key: 'n', label: 'Does not expire' }]} onChange={(x) => setHasExpiry(x === 'y')} />
      {hasExpiry ? <View style={{ marginTop: 10 }}><Field label="Expiry date" value={expires} onChangeText={setExpires} placeholder="YYYY-MM-DD" keyboardType="numbers-and-punctuation" maxLength={10} /></View> : null}
      <View style={{ height: 12 }} />
      <Btn title={file ? file.name : 'Choose file (PDF or photo)'} icon="paperclip" tone="ghost" onPress={pick} />
    </Sheet>
  );
}

const s = StyleSheet.create({
  heroK: { fontFamily: paFonts.bold, fontSize: 11, letterSpacing: 1, textTransform: 'uppercase', color: 'rgba(255,255,255,0.7)' },
  heroName: { fontFamily: paFonts.black, fontSize: 22, color: '#fff', marginTop: 4 },
  heroSub: { fontFamily: paFonts.regular, fontSize: 13, color: 'rgba(255,255,255,0.75)', marginTop: 4 },
  grid: { flexDirection: 'row', gap: 8, marginTop: 10 },
});
