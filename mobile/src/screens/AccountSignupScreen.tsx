import React, { useEffect, useState } from 'react';
import { Alert, Image, Pressable, StyleSheet, Text, View } from 'react-native';
import { Feather } from '@expo/vector-icons';
import * as ImagePicker from 'expo-image-picker';
import * as DocumentPicker from 'expo-document-picker';
import { api } from '../api/client';
import { MedicalScheme } from '../api/types';
import { apiErrorMessage, useAuth } from '../context/AuthContext';
import { Input, PrimaryButton } from '../components/UI';
import StepForm, { Step } from '../components/StepForm';
import { pa, paFonts, paRadius } from '../theme';

type Picked = { uri: string; name: string; mimeType?: string | null };

const EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

/**
 * Patient / driver sign-up as a step form, opened from the role chooser.
 *  Patient: About you → Login → Medical → Scheme → Documents (last three optional)
 *  Driver:  About you → Login
 * Nothing is sent until the last step; then one POST /auth/register.
 */
export default function AccountSignupScreen({ navigation, route }: any) {
  const role: 'patient' | 'driver' = route.params?.role === 'driver' ? 'driver' : 'patient';
  const { register } = useAuth();
  const [index, setIndex] = useState(0);
  const [busy, setBusy] = useState(false);

  // About you + login
  const [name, setName] = useState('');
  const [phone, setPhone] = useState('');
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [confirm, setConfirm] = useState('');
  const [showPw, setShowPw] = useState(false);
  const [referral, setReferral] = useState('');

  // Medical
  const [allergies, setAllergies] = useState('');
  const [chronic, setChronic] = useState('');
  const [ecName, setEcName] = useState('');
  const [ecPhone, setEcPhone] = useState('');

  // Scheme
  const [schemes, setSchemes] = useState<MedicalScheme[] | null>(null);
  const [schemeId, setSchemeId] = useState<number | null>(null);
  const [memberNo, setMemberNo] = useState('');
  const [depCode, setDepCode] = useState('');
  const [mainMember, setMainMember] = useState('');

  // Document
  const [docType, setDocType] = useState<'id' | 'medical_aid_card'>('id');
  const [file, setFile] = useState<Picked | null>(null);

  useEffect(() => {
    if (role !== 'patient') return;
    api
      .get<{ data: MedicalScheme[] } | MedicalScheme[]>('/medical-schemes')
      .then(({ data }) => setSchemes(Array.isArray(data) ? data : data.data))
      .catch(() => setSchemes([]));
  }, [role]);

  async function takePhoto() {
    const perm = await ImagePicker.requestCameraPermissionsAsync();
    if (!perm.granted) {
      Alert.alert('Camera permission needed', 'Enable camera access to photograph your document.');
      return;
    }
    const r = await ImagePicker.launchCameraAsync({ quality: 0.8 });
    if (r.canceled || !r.assets?.[0]) return;
    const a = r.assets[0];
    setFile({ uri: a.uri, name: a.fileName ?? `document-${Date.now()}.jpg`, mimeType: a.mimeType ?? 'image/jpeg' });
  }

  async function pickFile() {
    const r = await DocumentPicker.getDocumentAsync({ type: ['image/*', 'application/pdf'], copyToCacheDirectory: true });
    if (r.canceled || !r.assets?.[0]) return;
    const a = r.assets[0];
    setFile({ uri: a.uri, name: a.name, mimeType: a.mimeType });
  }

  async function finish() {
    setBusy(true);
    try {
      const account = {
        name: name.trim(),
        email: email.trim().toLowerCase(),
        phone: phone.trim() || undefined,
        password,
        referral_code: referral.trim().toUpperCase() || undefined,
      };
      if (role === 'driver') {
        await register({ ...account, role: 'driver' });
        return;
      }
      await register({
        ...account,
        role: 'patient',
        allergies: allergies.trim() || undefined,
        chronic_conditions: chronic.trim() || undefined,
        emergency_contact_name: ecName.trim() || undefined,
        emergency_contact_phone: ecPhone.trim() || undefined,
        ...(schemeId
          ? {
              medical_scheme_id: schemeId,
              member_number: memberNo.trim() || undefined,
              dependant_code: depCode.trim() || undefined,
              main_member_name: mainMember.trim() || undefined,
            }
          : {}),
        document: file ?? undefined,
        document_type: file ? docType : undefined,
      } as any);
    } catch (e) {
      Alert.alert('Could not create account', apiErrorMessage(e, 'Please check your details and try again.'));
    } finally {
      setBusy(false);
    }
  }

  const about: Step = {
    key: 'about',
    title: 'About you',
    subtitle: role === 'driver' ? 'Your name as it appears on your driver’s licence.' : 'So doctors and drivers know who they are helping.',
    check: () => (name.trim().length < 2 ? 'Please enter your full name.' : phone && phone.replace(/\D/g, '').length < 9 ? 'That phone number looks too short.' : null),
    content: (
      <>
        <Input label="Full name" value={name} onChangeText={setName} placeholder="Jane Doe" autoComplete="name" />
        <Input label={role === 'driver' ? 'Mobile number' : 'Mobile number (optional)'} keyboardType="phone-pad" value={phone} onChangeText={setPhone} placeholder="+27 71 234 5678" autoComplete="tel" />
      </>
    ),
  };
  if (role === 'driver') {
    const prev = about.check!;
    about.check = () => prev() ?? (phone.replace(/\D/g, '').length < 9 ? 'Please add your mobile number so dispatch can reach you.' : null);
  }

  const login: Step = {
    key: 'login',
    title: 'Your login',
    subtitle: 'You will sign in with this email and password.',
    check: () => {
      if (!EMAIL.test(email.trim())) return 'Please enter a valid email address.';
      if (password.length < 8) return 'Your password needs at least 8 characters.';
      if (password !== confirm) return 'The two passwords do not match.';
      return null;
    },
    content: (
      <>
        <Input label="Email" autoCapitalize="none" keyboardType="email-address" value={email} onChangeText={setEmail} placeholder="you@example.com" autoComplete="email" />
        <Input label="Password" secureTextEntry={!showPw} value={password} onChangeText={setPassword} placeholder="At least 8 characters" />
        <Input label="Confirm password" secureTextEntry={!showPw} value={confirm} onChangeText={setConfirm} placeholder="Type it again" />
        <Pressable onPress={() => setShowPw((s) => !s)} style={styles.inline}>
          <Feather name={showPw ? 'eye-off' : 'eye'} size={15} color={pa.muted} />
          <Text style={styles.inlineText}>{showPw ? 'Hide passwords' : 'Show passwords'}</Text>
        </Pressable>
        <Input label="Referral code (optional)" autoCapitalize="characters" autoCorrect={false} value={referral} onChangeText={setReferral} placeholder="From a friend's invite" maxLength={20} />
      </>
    ),
  };

  const medical: Step = {
    key: 'medical',
    title: 'Medical details',
    subtitle: 'Optional, but it helps a doctor treat you faster in an emergency.',
    optional: true,
    content: (
      <>
        <Input label="Allergies" value={allergies} onChangeText={setAllergies} placeholder="e.g. Penicillin" />
        <Input label="Chronic conditions" value={chronic} onChangeText={setChronic} placeholder="e.g. Asthma, diabetes" />
        <Input label="Emergency contact name" value={ecName} onChangeText={setEcName} />
        <Input label="Emergency contact mobile" keyboardType="phone-pad" value={ecPhone} onChangeText={setEcPhone} />
      </>
    ),
  };

  const scheme: Step = {
    key: 'scheme',
    title: 'Medical scheme',
    subtitle: 'Paying cash? Skip this and add it later from your profile.',
    optional: true,
    content: (
      <>
        <View style={styles.chips}>
          {(schemes ?? []).map((s) => {
            const on = s.id === schemeId;
            return (
              <Pressable key={s.id} onPress={() => setSchemeId(on ? null : s.id)} style={[styles.chip, on && styles.chipOn]}>
                <Text style={[styles.chipText, on && styles.chipTextOn]}>{s.name}</Text>
              </Pressable>
            );
          })}
        </View>
        {schemes === null ? <Text style={styles.hint}>Loading schemes…</Text> : null}
        {schemes && !schemes.length ? <Text style={styles.hint}>Schemes could not be loaded. You can add yours later.</Text> : null}
        {schemeId ? (
          <View style={{ marginTop: 14 }}>
            <Input label="Member number" value={memberNo} onChangeText={setMemberNo} />
            <Input label="Dependant code" value={depCode} onChangeText={setDepCode} />
            <Input label="Main member name" value={mainMember} onChangeText={setMainMember} />
          </View>
        ) : null}
      </>
    ),
  };

  const docs: Step = {
    key: 'document',
    title: 'ID or medical aid card',
    subtitle: 'Optional. A photo speeds up checks at a clinic or pharmacy.',
    content: (
      <>
        <View style={styles.seg}>
          {([
            ['id', 'ID document'],
            ['medical_aid_card', 'Medical aid card'],
          ] as const).map(([k, l]) => (
            <Pressable key={k} onPress={() => setDocType(k)} style={[styles.segItem, docType === k && styles.segOn]}>
              <Text style={[styles.segText, docType === k && styles.segTextOn]}>{l}</Text>
            </Pressable>
          ))}
        </View>
        {file ? (
          <View>
            {file.mimeType?.includes('pdf') ? (
              <View style={styles.drop}><Feather name="file-text" size={26} color={pa.ink} /><Text style={styles.dropText} numberOfLines={1}>{file.name}</Text></View>
            ) : (
              <Image source={{ uri: file.uri }} style={styles.preview} resizeMode="cover" />
            )}
            <Text style={[styles.inlineText, { textAlign: 'center', marginBottom: 12 }]} onPress={() => setFile(null)}>Remove</Text>
          </View>
        ) : (
          <View style={styles.drop}>
            <Feather name="camera" size={24} color={pa.muted2} />
            <Text style={styles.dropText}>Take a photo or choose a file</Text>
          </View>
        )}
        <View style={{ flexDirection: 'row', gap: 10 }}>
          <View style={{ flex: 1 }}><PrimaryButton title="Camera" variant="outline" onPress={takePhoto} /></View>
          <View style={{ flex: 1 }}><PrimaryButton title="Files" variant="outline" onPress={pickFile} /></View>
        </View>
        <Text style={[styles.hint, { marginTop: 12 }]}>No document? Tap “Create account” and add it later.</Text>
      </>
    ),
  };

  const steps = role === 'driver' ? [about, login] : [about, login, medical, scheme, docs];

  return (
    <StepForm
      heading={role === 'driver' ? 'Shuttle driver account' : 'Patient account'}
      steps={steps}
      index={index}
      onIndex={setIndex}
      onExit={() => navigation.goBack()}
      onFinish={finish}
      finishLabel={role === 'driver' ? 'Create driver account' : 'Create account'}
      busy={busy}
    />
  );
}

const styles = StyleSheet.create({
  inline: { flexDirection: 'row', alignItems: 'center', gap: 6, marginTop: -4, marginBottom: 14 },
  inlineText: { fontFamily: paFonts.semibold, fontSize: 13, color: pa.muted },
  hint: { fontFamily: paFonts.regular, fontSize: 12, color: pa.muted, lineHeight: 17 },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  chip: { borderWidth: 1, borderColor: pa.line, borderRadius: 999, paddingHorizontal: 14, paddingVertical: 8, backgroundColor: pa.surface },
  chipOn: { backgroundColor: pa.signal, borderColor: pa.signal },
  chipText: { fontFamily: paFonts.medium, fontSize: 13, color: pa.ink },
  chipTextOn: { color: '#fff', fontFamily: paFonts.bold },
  seg: { flexDirection: 'row', backgroundColor: pa.lineSoft, borderRadius: 999, padding: 4, marginBottom: 14 },
  segItem: { flex: 1, paddingVertical: 9, borderRadius: 999, alignItems: 'center' },
  segOn: { backgroundColor: pa.surface, shadowColor: pa.ink, shadowOpacity: 0.08, shadowRadius: 6, shadowOffset: { width: 0, height: 2 }, elevation: 2 },
  segText: { fontFamily: paFonts.medium, fontSize: 13, color: pa.muted },
  segTextOn: { fontFamily: paFonts.bold, color: pa.ink },
  drop: { height: 150, borderWidth: 1.5, borderStyle: 'dashed', borderColor: pa.line, borderRadius: paRadius.sm, alignItems: 'center', justifyContent: 'center', gap: 8, marginBottom: 12, backgroundColor: pa.surface2 },
  dropText: { fontFamily: paFonts.regular, fontSize: 13, color: pa.muted, paddingHorizontal: 12 },
  preview: { width: '100%', height: 170, borderRadius: paRadius.sm, marginBottom: 8 },
});
