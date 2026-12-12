import React, { useState } from 'react';
import { Alert, Linking, Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { Feather } from '@expo/vector-icons';
import * as DocumentPicker from 'expo-document-picker';
import { api, apiErrorMessage } from '../api/client';
import { Input, PrimaryButton } from '../components/UI';
import AuthBackground, { useLoginLook } from '../components/auth/AuthBackground';
import StepForm, { Step } from '../components/StepForm';
import type { ProviderField, ProviderType } from '../services/signup';
import { websiteUrl } from '../services/siteContent';
import { colors, font, radius, spacing } from '../theme';

type Doc = { uri: string; name: string; mimeType?: string | null };

const SPECIALTIES = ['General practice', 'Paediatrics', 'Gynaecology', 'Internal medicine', 'Psychiatry', 'Dermatology', 'Orthopaedics', 'Cardiology', 'Dentistry', 'Other'];

/**
 * Provider sign-up (doctor, practice, pharmacy, laboratory, radiology,
 * allied). Fields and labels come from the server per type. Creates the
 * provider's own login (inactive) + an application that an admin approves in
 * Staff → Provider applications; approval activates the login.
 */
export default function ProviderSignupScreen({ navigation, route }: any) {
  const type: ProviderType = route.params.type;
  const categories: { key: string; label: string }[] = route.params.categories ?? [];
  const intro: string = route.params.intro ?? '';
  const documentsHint: string = route.params.documentsHint ?? '';
  const look = useLoginLook();
  const has = (f: ProviderField) => type.fields.includes(f);
  const req = (f: ProviderField) => type.required.includes(f);

  const [f, setF] = useState<Record<string, string>>({});
  const [docs, setDocs] = useState<Doc[]>([]);
  const [agree, setAgree] = useState(false);
  const [busy, setBusy] = useState(false);
  const [index, setIndex] = useState(0);
  const [done, setDone] = useState<{ message: string; reference: string } | null>(null);
  const set = (k: string) => (v: string) => setF((s) => ({ ...s, [k]: v }));

  async function addDoc() {
    try {
      const r = await DocumentPicker.getDocumentAsync({ type: ['image/*', 'application/pdf'], copyToCacheDirectory: true, multiple: true });
      if (r.canceled) return;
      const picked = r.assets.map((a) => ({ uri: a.uri, name: a.name, mimeType: a.mimeType }));
      setDocs((d) => [...d, ...picked].slice(0, 6));
    } catch {
      Alert.alert('Could not open files', 'Please try again.');
    }
  }

  const EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
  const fieldName = (k: string) => (k === 'hpcsa_sapc_no' ? type.number_label : k === 'category' ? 'the kind of service' : k === 'business_name' ? type.business_label.toLowerCase() : k.replace(/_/g, ' '));
  const needAll = (keys: string[]): string | null => {
    for (const k of keys) if (req(k as ProviderField) && !f[k]?.trim()) return `Please add ${fieldName(k)}.`;
    return null;
  };
  const checkLogin = (): string | null => {
    if (!f.name?.trim()) return 'Please add your full name.';
    if (!EMAIL.test(f.email?.trim() ?? '')) return 'Please enter a valid email address.';
    if ((f.phone ?? '').replace(/\D/g, '').length < 9) return 'Please add your mobile number.';
    if ((f.password ?? '').length < 8) return 'Your password needs at least 8 characters.';
    if (f.password !== f.password_confirm) return 'The two passwords do not match.';
    return null;
  };
  const checkPractice = (): string | null => {
    if (type.business_required && !f.business_name?.trim()) return `Please add ${type.business_label.toLowerCase()}.`;
    return needAll(['category', 'specialization', 'hpcsa_sapc_no', 'registration_no']);
  };
  const checkAddress = (): string | null => needAll(['address', 'city']);
  const missing = (): string | null => checkLogin() ?? checkPractice() ?? checkAddress() ?? needAll(type.required) ?? (agree ? null : 'Please tick that you agree to the terms.');

  async function submit() {
    const m = missing();
    if (m) {
      Alert.alert('Almost there', m);
      return;
    }
    setBusy(true);
    try {
      const form = new FormData();
      form.append('provider_type', type.key);
      Object.entries(f).forEach(([k, v]) => {
        if (k === 'password_confirm') return;
        if (v && v.trim()) form.append(k, k === 'email' ? v.trim().toLowerCase() : v.trim());
      });
      form.append('accept_terms', '1');
      form.append('accept_health_data', '1');
      docs.forEach((d) => form.append('documents[]', { uri: d.uri, name: d.name, type: d.mimeType ?? 'application/octet-stream' } as any));
      const { data } = await api.post('/auth/register-provider', form, { headers: { 'Content-Type': 'multipart/form-data' }, timeout: 120000 });
      setDone({ message: data?.message ?? 'Application received.', reference: data?.data?.reference ?? '' });
    } catch (e) {
      Alert.alert('Could not send your application', apiErrorMessage(e, 'Please check your details and try again.'));
    } finally {
      setBusy(false);
    }
  }

  if (done) {
    return (
      <AuthBackground screen="signup" look={look}>
        <ScrollView contentContainerStyle={styles.container}>
          <View style={[styles.card, { alignItems: 'center' }]}>
            <View style={styles.okIcon}>
              <Feather name="check" size={30} color="#fff" />
            </View>
            <Text style={styles.doneTitle}>Application sent</Text>
            {done.reference ? <Text style={styles.ref}>Reference {done.reference}</Text> : null}
            <Text style={styles.doneBody}>{done.message}</Text>
            <View style={{ alignSelf: 'stretch', marginTop: spacing.lg }}>
              <PrimaryButton title="Back to sign in" onPress={() => navigation.navigate('Login')} />
            </View>
          </View>
        </ScrollView>
      </AuthBackground>
    );
  }

  const loginStep: Step = {
    key: 'login',
    title: 'Your login',
    subtitle: intro || type.description,
    check: checkLogin,
    content: (
      <>
        <Input label={type.key === 'doctor' ? 'Full name (as registered)' : 'Your full name'} value={f.name ?? ''} onChangeText={set('name')} placeholder="Dr. Jane Doe" />
        <Input label="Email" autoCapitalize="none" keyboardType="email-address" value={f.email ?? ''} onChangeText={set('email')} placeholder="you@practice.co.za" />
        <Input label="Mobile number" keyboardType="phone-pad" value={f.phone ?? ''} onChangeText={set('phone')} placeholder="071 234 5678" />
        <Input label="Password" secureTextEntry value={f.password ?? ''} onChangeText={set('password')} placeholder="At least 8 characters" />
        <Input label="Confirm password" secureTextEntry value={f.password_confirm ?? ''} onChangeText={set('password_confirm')} placeholder="Type it again" />
      </>
    ),
  };

  const practiceStep: Step = {
    key: 'practice',
    title: 'Practice details',
    subtitle: 'We check these against the professional register before you go live.',
    check: checkPractice,
    content: (
      <>
        {has('business_name') ? <Input label={type.business_label + (type.business_required ? '' : ' (optional)')} value={f.business_name ?? ''} onChangeText={set('business_name')} /> : null}
        {has('category') && categories.length ? (
          <View style={{ marginBottom: spacing.md }}>
            <Text style={styles.label}>Kind of service</Text>
            <View style={styles.chips}>
              {categories.map((c) => (
                <Pressable key={c.key} onPress={() => set('category')(c.key)} style={[styles.chip, f.category === c.key && styles.chipOn]}>
                  <Text style={[styles.chipText, f.category === c.key && { color: '#fff' }]}>{c.label}</Text>
                </Pressable>
              ))}
            </View>
          </View>
        ) : null}
        {has('specialization') ? (
          <View style={{ marginBottom: spacing.md }}>
            <Text style={styles.label}>Specialty{req('specialization') ? '' : ' (optional)'}</Text>
            <View style={styles.chips}>
              {SPECIALTIES.map((sp) => (
                <Pressable key={sp} onPress={() => set('specialization')(sp === 'Other' ? '' : sp)} style={[styles.chip, f.specialization === sp && styles.chipOn]}>
                  <Text style={[styles.chipText, f.specialization === sp && { color: '#fff' }]}>{sp}</Text>
                </Pressable>
              ))}
            </View>
            {!SPECIALTIES.includes(f.specialization ?? '') ? (
              <View style={{ marginTop: spacing.sm }}>
                <Input value={f.specialization ?? ''} onChangeText={set('specialization')} placeholder="Type your specialty" />
              </View>
            ) : null}
          </View>
        ) : null}
        {has('hpcsa_sapc_no') ? <Input label={type.number_label + (req('hpcsa_sapc_no') ? '' : ' (optional)')} autoCapitalize="characters" value={f.hpcsa_sapc_no ?? ''} onChangeText={set('hpcsa_sapc_no')} /> : null}
        {has('registration_no') ? <Input label={'Company / registration number' + (req('registration_no') ? '' : ' (optional)')} autoCapitalize="characters" value={f.registration_no ?? ''} onChangeText={set('registration_no')} /> : null}
        {!has('business_name') && !has('category') && !has('specialization') && !has('hpcsa_sapc_no') && !has('registration_no') ? (
          <Text style={styles.hint}>Nothing extra needed here. Tap Next.</Text>
        ) : null}
      </>
    ),
  };

  const addressStep: Step = {
    key: 'address',
    title: 'Where you work',
    subtitle: 'Patients nearby see you first.',
    check: checkAddress,
    content: (
      <>
        {has('address') ? <Input label={'Street address' + (req('address') ? '' : ' (optional)')} value={f.address ?? ''} onChangeText={set('address')} placeholder="12 Main Road, Rosebank" /> : null}
        {has('city') ? <Input label={'Town / city' + (req('city') ? '' : ' (optional)')} value={f.city ?? ''} onChangeText={set('city')} placeholder="Johannesburg" /> : null}
      </>
    ),
  };

  const docsStep: Step = {
    key: 'documents',
    title: 'Documents',
    subtitle: documentsHint || 'Add your registration certificate and ID (PDF or photo).',
    optional: true,
    content: (
      <>
        {docs.map((d, i) => (
          <View key={d.uri + i} style={styles.doc}>
            <Feather name={d.mimeType?.includes('pdf') ? 'file-text' : 'image'} size={16} color={colors.secondary} />
            <Text style={styles.docName} numberOfLines={1}>{d.name}</Text>
            <Pressable onPress={() => setDocs((x) => x.filter((_, j) => j !== i))} hitSlop={10}>
              <Feather name="x" size={16} color={colors.gray600} />
            </Pressable>
          </View>
        ))}
        {!docs.length ? <Text style={[styles.hint, { marginBottom: spacing.md }]}>No documents yet. You can also email them later, but adding them now speeds up approval.</Text> : null}
        {docs.length < 6 ? <PrimaryButton title={docs.length ? 'Add another document' : 'Add documents'} variant="outline" onPress={addDoc} /> : null}
      </>
    ),
  };

  const agreeStep: Step = {
    key: 'agree',
    title: 'Agree & send',
    subtitle: 'Check your details, then send your application.',
    check: () => missing(),
    content: (
      <>
        <View style={styles.summary}>
          <SummaryRow k="Joining as" v={type.label} />
          <SummaryRow k="Name" v={f.name} />
          <SummaryRow k="Email" v={f.email} />
          {f.business_name ? <SummaryRow k={type.business_label} v={f.business_name} /> : null}
          {f.hpcsa_sapc_no ? <SummaryRow k={type.number_label} v={f.hpcsa_sapc_no} /> : null}
          {f.city ? <SummaryRow k="Town / city" v={f.city} /> : null}
          <SummaryRow k="Documents" v={docs.length ? `${docs.length} attached` : 'None'} />
        </View>
        <Pressable onPress={() => setAgree((a) => !a)} style={styles.agree}>
          <Feather name={agree ? 'check-square' : 'square'} size={20} color={agree ? colors.primary : colors.gray600} />
          <Text style={styles.agreeText}>
            I agree to the{' '}
            <Text style={styles.agreeLink} onPress={() => Linking.openURL(websiteUrl('/terms'))}>terms of use</Text> and{' '}
            <Text style={styles.agreeLink} onPress={() => Linking.openURL(websiteUrl('/privacy'))}>privacy policy (POPIA)</Text>, and confirm my registration details are correct.
          </Text>
        </Pressable>
        <Text style={styles.hint}>You can sign in with this email and password once we approve you.</Text>
      </>
    ),
  };

  const steps = [loginStep, practiceStep, ...(has('address') || has('city') ? [addressStep] : []), docsStep, agreeStep];

  return (
    <StepForm
      heading={`Join as: ${type.label}`}
      steps={steps}
      index={index}
      onIndex={setIndex}
      onExit={() => navigation.goBack()}
      onFinish={submit}
      finishLabel="Send application"
      busy={busy}
    />
  );
}

function SummaryRow({ k, v }: { k: string; v?: string }) {
  return (
    <View style={styles.sumRow}>
      <Text style={styles.sumK}>{k}</Text>
      <Text style={styles.sumV} numberOfLines={1}>{v || '—'}</Text>
    </View>
  );
}

const styles = StyleSheet.create({
  container: { flexGrow: 1, padding: spacing.lg, paddingTop: spacing.xl * 1.5 },
  back: { flexDirection: 'row', alignItems: 'center', gap: 6, marginBottom: spacing.md },
  backText: { fontFamily: font.semibold, fontSize: 14 },
  title: { fontFamily: font.bold, fontSize: 24, color: colors.secondary },
  subtitle: { fontFamily: font.regular, fontSize: 14, color: colors.gray600, marginTop: spacing.xs, marginBottom: spacing.md, lineHeight: 20 },
  card: { backgroundColor: '#FFFFFF', borderRadius: radius.lg, padding: spacing.lg },
  section: { fontFamily: font.bold, fontSize: 16, marginTop: spacing.sm, marginBottom: spacing.sm },
  label: { fontFamily: font.medium, fontSize: 13, color: colors.gray600, marginBottom: 6 },
  hint: { fontFamily: font.regular, fontSize: 12, color: colors.gray600, marginBottom: spacing.sm, lineHeight: 17 },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: 6 },
  chip: { borderWidth: 1, borderColor: colors.gray300, borderRadius: 999, paddingHorizontal: 12, paddingVertical: 7, backgroundColor: '#fff' },
  chipOn: { backgroundColor: colors.primary, borderColor: colors.primary },
  chipText: { fontFamily: font.medium, fontSize: 13, color: colors.secondary },
  doc: { flexDirection: 'row', alignItems: 'center', gap: 8, borderWidth: 1, borderColor: colors.gray300, borderRadius: radius.md, padding: 10, marginBottom: 8, backgroundColor: '#fff' },
  docName: { flex: 1, fontFamily: font.regular, fontSize: 13, color: colors.secondary },
  agree: { flexDirection: 'row', gap: 10, alignItems: 'flex-start', marginVertical: spacing.md },
  summary: { borderWidth: 1, borderColor: colors.gray100, borderRadius: radius.md, backgroundColor: colors.gray50, paddingHorizontal: 12, paddingVertical: 4 },
  sumRow: { flexDirection: 'row', justifyContent: 'space-between', gap: 12, paddingVertical: 8, borderBottomWidth: StyleSheet.hairlineWidth, borderBottomColor: colors.gray200 },
  sumK: { fontFamily: font.medium, fontSize: 13, color: colors.gray600 },
  sumV: { flex: 1, textAlign: 'right', fontFamily: font.semibold, fontSize: 13, color: colors.secondary },
  agreeText: { flex: 1, fontFamily: font.regular, fontSize: 13, color: colors.gray600, lineHeight: 19 },
  agreeLink: { fontFamily: font.semibold, color: colors.primary },
  okIcon: { width: 60, height: 60, borderRadius: 30, backgroundColor: '#12805C', alignItems: 'center', justifyContent: 'center', marginBottom: spacing.md },
  doneTitle: { fontFamily: font.bold, fontSize: 22, color: colors.secondary },
  ref: { fontFamily: font.semibold, fontSize: 13, color: colors.gray600, marginTop: 4 },
  doneBody: { fontFamily: font.regular, fontSize: 14, color: colors.gray600, textAlign: 'center', marginTop: spacing.sm, lineHeight: 20 },
});
