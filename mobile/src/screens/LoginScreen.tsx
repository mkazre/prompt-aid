import React, { useState } from 'react';
import { Alert, KeyboardAvoidingView, Platform, Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { Feather } from '@expo/vector-icons';
import { PaBrandStrip } from '../components/pa';
import { StatusBar } from 'expo-status-bar';
import { apiErrorMessage, useAuth } from '../context/AuthContext';
import { Input, PrimaryButton } from '../components/UI';
import AuthBackground, { lookTheme, useLoginLook } from '../components/auth/AuthBackground';
import { colors, font, pa, radius, spacing } from '../theme';

/**
 * Sign in. Background photo / overlay / heading come from the admin
 * (Staff → Site content → Sign up & sign in) — no app update needed.
 * "Prompt Aid team" switches the heading for sales reps, field officers and
 * staff; the app opens the right area from the account itself either way.
 */
export default function LoginScreen({ navigation, route }: any) {
  const { login } = useAuth();
  const look = useLoginLook();
  const t = lookTheme(look, 'login');
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [loading, setLoading] = useState(false);
  const [team, setTeam] = useState<boolean>(!!route?.params?.team);

  async function handleLogin() {
    setLoading(true);
    try {
      await login(email.trim(), password);
    } catch (e: any) {
      // Provider sign-ups waiting for approval get the "being reviewed" message from the server.
      const pending = e?.response?.data?.code === 'pending_approval';
      Alert.alert(pending ? 'Application in review' : 'Sign in failed', apiErrorMessage(e, 'Check your email and password and try again.'));
    } finally {
      setLoading(false);
    }
  }

  const labelColor = t.card ? undefined : t.text;

  return (
    <AuthBackground screen="login" look={look}>
      {t.active ? <StatusBar style={look?.text_theme === 'dark' ? 'dark' : 'light'} /> : null}
      <KeyboardAvoidingView style={{ flex: 1 }} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
        <ScrollView contentContainerStyle={styles.container} keyboardShouldPersistTaps="handled">
          <PaBrandStrip style={{ borderRadius: 2, width: 64, marginBottom: spacing.lg }} />
          {team ? (
            <View style={styles.teamTag}>
              <Feather name="briefcase" size={13} color={pa.beacon} />
              <Text style={styles.teamTagText}>Prompt Aid team</Text>
            </View>
          ) : null}
          <Text style={[styles.title, { color: t.text }]}>{team ? 'Team sign in' : look?.title || 'Welcome back'}</Text>
          <Text style={[styles.subtitle, { color: t.muted }]}>
            {team ? 'Sales reps, field officers, agents and staff: sign in with your work email and password.' : look?.subtitle || 'Sign in to manage your appointments and rides.'}
          </Text>

          <View style={t.active && t.card ? styles.card : null}>
            <Input label={team ? 'Work email' : 'Email'} labelColor={labelColor} autoCapitalize="none" keyboardType="email-address" value={email} onChangeText={setEmail} placeholder={team ? 'you@promptaid.co.za' : 'you@example.com'} autoComplete="email" />
            <Input label="Password" labelColor={labelColor} secureTextEntry value={password} onChangeText={setPassword} placeholder="••••••••" />
            <PrimaryButton title="Sign in" onPress={handleLogin} loading={loading} disabled={!email || !password} />
          </View>

          <View style={styles.footer}>
            <Text style={[styles.footerText, { color: t.muted }]}>No account yet?</Text>
            <Text style={[styles.link, { color: t.link }]} onPress={() => navigation.navigate('Register')}>
              {' '}Create one free
            </Text>
          </View>
          <Text style={[styles.providers, { color: t.muted }]} onPress={() => navigation.navigate('Register', { providers: true })}>
            Doctor, practice, pharmacy, lab or driver? <Text style={{ color: t.link, fontFamily: font.semibold }}>Join Prompt Aid</Text>
          </Text>
          <Pressable onPress={() => setTeam((x) => !x)} style={({ pressed }) => [styles.teamLink, pressed && { opacity: 0.7 }]} hitSlop={8}>
            <Feather name={team ? 'user' : 'briefcase'} size={14} color={t.link} />
            <Text style={[styles.teamLinkText, { color: t.link }]}>{team ? 'Patient or provider sign in' : 'Sales team sign in'}</Text>
          </Pressable>
        </ScrollView>
      </KeyboardAvoidingView>
    </AuthBackground>
  );
}

const styles = StyleSheet.create({
  container: { flexGrow: 1, justifyContent: 'center', padding: spacing.lg },
  title: { fontFamily: font.bold, fontSize: 28, letterSpacing: -0.5, color: colors.secondary },
  subtitle: { fontFamily: font.regular, fontSize: 14, color: colors.gray600, marginTop: spacing.xs, marginBottom: spacing.lg },
  card: { backgroundColor: '#FFFFFF', borderRadius: radius.xl, padding: spacing.lg, shadowColor: '#0B1B3F', shadowOpacity: 0.14, shadowRadius: 20, shadowOffset: { width: 0, height: 10 }, elevation: 6 },
  footer: { flexDirection: 'row', justifyContent: 'center', marginTop: spacing.lg },
  footerText: { fontFamily: font.regular, color: colors.gray600 },
  link: { fontFamily: font.semibold, color: colors.primary },
  providers: { fontFamily: font.regular, fontSize: 13, textAlign: 'center', marginTop: spacing.md },
  teamLink: { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 6, marginTop: spacing.lg, alignSelf: 'center', paddingHorizontal: 14, paddingVertical: 8, borderRadius: 999, borderWidth: 1, borderColor: 'rgba(11,27,63,0.12)' },
  teamLinkText: { fontFamily: font.semibold, fontSize: 13 },
  teamTag: { flexDirection: 'row', alignItems: 'center', gap: 6, alignSelf: 'flex-start', backgroundColor: pa.navy, paddingHorizontal: 10, paddingVertical: 4, borderRadius: 999, marginBottom: spacing.sm },
  teamTagText: { fontFamily: font.bold, fontSize: 12, color: '#fff' },
});
