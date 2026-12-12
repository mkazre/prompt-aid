import React, { useEffect, useState } from 'react';
import { ActivityIndicator, Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { Feather } from '@expo/vector-icons';
import { PaBrandStrip } from '../components/pa';
import AuthBackground, { lookTheme, useLoginLook } from '../components/auth/AuthBackground';
import { cachedSignupOptions, getSignupOptions, ProviderType, SignupOptions } from '../services/signup';
import { colors, font, radius, shadow, spacing } from '../theme';

type Choice = 'patient' | 'driver' | string; // string = a provider type key

/**
 * "Create an account": choose who you are first, then a short step form.
 *  - Patient → AccountSignup (about you, login, medical, scheme, document).
 *  - Driver  → AccountSignup (about you, login; approved in Staff → Drivers).
 *  - Doctor, practice, pharmacy, laboratory, radiology, allied → the provider
 *    form (ProviderSignup); their login works once an admin approves it.
 * The list comes from the server (Staff → Site content → Sign up & sign in).
 */
export default function RegisterScreen({ navigation }: any) {
  const look = useLoginLook();
  const t = lookTheme(look, 'signup');
  const [opts, setOpts] = useState<SignupOptions | null>(cachedSignupOptions());

  useEffect(() => {
    getSignupOptions().then(setOpts);
  }, []);

  function pick(c: Choice, provider?: ProviderType) {
    if (provider) {
      navigation.navigate('ProviderSignup', { type: provider, categories: opts?.categories ?? [], intro: opts?.intro ?? '', documentsHint: opts?.documents_hint ?? '' });
      return;
    }
    navigation.navigate('AccountSignup', { role: c });
  }

  const showPatient = opts ? opts.patient_open : true;
  const showDriver = opts ? opts.driver_open : true;

  return (
    <AuthBackground screen="signup" look={look}>
      <ScrollView contentContainerStyle={styles.container}>
        <PaBrandStrip style={{ borderRadius: 2, marginBottom: spacing.lg, width: 64 }} />
        <Text style={[styles.title, { color: t.text }]}>Create your account</Text>
        <Text style={[styles.subtitle, { color: t.muted }]}>Who are you joining as? We'll take you through a few short steps.</Text>

        <View style={styles.grid}>
          {showPatient ? <Tile icon="user" label="Patient" sub="Book doctors, shuttles and medicine · 5 short steps" onPress={() => pick('patient')} /> : null}
          {showDriver ? <Tile icon="truck" label="Shuttle driver" sub="Drive patients to their care · 2 steps" onPress={() => pick('driver')} /> : null}
          {(opts?.types ?? []).map((p) => (
            <Tile key={p.key} icon={(p.icon as any) || 'briefcase'} label={p.label} sub={p.description} onPress={() => pick(p.key, p)} />
          ))}
        </View>
        {!opts ? <ActivityIndicator color={t.text} style={{ marginBottom: spacing.md }} /> : null}
        {opts && opts.types.length ? (
          <Text style={[styles.note, { color: t.muted }]}>Healthcare providers: we verify your registration before your profile goes live. You choose your own password now and can sign in once approved.</Text>
        ) : null}

        <View style={styles.footer}>
          <Text style={[styles.footerText, { color: t.muted }]}>Already have an account?</Text>
          <Text style={[styles.link, { color: t.link }]} onPress={() => navigation.navigate('Login')}>
            {' '}Sign in
          </Text>
        </View>
      </ScrollView>
    </AuthBackground>
  );
}

function Tile({ icon, label, sub, onPress }: { icon: keyof typeof Feather.glyphMap; label: string; sub: string; onPress: () => void }) {
  return (
    <Pressable onPress={onPress} style={({ pressed }) => [styles.tile, pressed && { opacity: 0.85, transform: [{ scale: 0.99 }] }]}>
      <View style={styles.tileIcon}>
        <Feather name={Feather.glyphMap[icon] ? icon : 'briefcase'} size={18} color={colors.primary} />
      </View>
      <View style={{ flex: 1 }}>
        <Text style={styles.tileLabel}>{label}</Text>
        <Text style={styles.tileSub} numberOfLines={2}>{sub}</Text>
      </View>
      <View style={styles.go}><Feather name="arrow-right" size={16} color={colors.primary} /></View>
    </Pressable>
  );
}

const styles = StyleSheet.create({
  container: { flexGrow: 1, justifyContent: 'center', padding: spacing.lg, paddingTop: spacing.xl * 1.5 },
  title: { fontFamily: font.bold, fontSize: 28, letterSpacing: -0.5, color: colors.secondary },
  subtitle: { fontFamily: font.regular, fontSize: 14, color: colors.gray600, marginTop: spacing.xs, marginBottom: spacing.md },
  grid: { gap: spacing.sm, marginBottom: spacing.md },
  tile: { flexDirection: 'row', alignItems: 'center', gap: spacing.sm + 4, backgroundColor: '#FFFFFF', borderRadius: radius.lg, borderWidth: 1, borderColor: colors.gray100, padding: spacing.md, ...shadow.card },
  go: { width: 30, height: 30, borderRadius: 15, backgroundColor: colors.primaryLight, alignItems: 'center', justifyContent: 'center' },
  tileIcon: { width: 42, height: 42, borderRadius: 12, alignItems: 'center', justifyContent: 'center', backgroundColor: colors.primaryLight },
  tileLabel: { fontFamily: font.semibold, fontSize: 15, color: colors.secondary },
  tileSub: { fontFamily: font.regular, fontSize: 12, color: colors.gray600, marginTop: 1 },
  note: { fontFamily: font.regular, fontSize: 12, lineHeight: 17, marginBottom: spacing.sm },
  footer: { flexDirection: 'row', justifyContent: 'center', marginTop: spacing.lg },
  footerText: { fontFamily: font.regular, color: colors.gray600 },
  link: { fontFamily: font.semibold, color: colors.primary },
});
