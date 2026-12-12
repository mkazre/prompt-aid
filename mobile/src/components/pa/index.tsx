import React from 'react';
import {
  ActivityIndicator,
  Pressable,
  StyleProp,
  StyleSheet,
  Text,
  TextInput,
  TextInputProps,
  TextStyle,
  View,
  ViewStyle,
} from 'react-native';
import { LinearGradient } from 'expo-linear-gradient';
import { pa, paFonts, paGradients, paRadius, paShadow, type } from '../../theme';

/**
 * Component layer matching the website's premium skin (pa-site.css):
 * rounded cards with a soft shadow, red gradient pill buttons, pill badges,
 * navy hero surfaces. New screens should use these.
 */

export function PaCard({ children, style, dark }: { children: React.ReactNode; style?: StyleProp<ViewStyle>; dark?: boolean }) {
  return <View style={[styles.card, dark && styles.cardDark, style]}>{children}</View>;
}

export function PaButton({
  title,
  onPress,
  loading,
  disabled,
  variant = 'primary',
  style,
  small,
}: {
  title: string;
  onPress: () => void;
  loading?: boolean;
  disabled?: boolean;
  variant?: 'primary' | 'ghost' | 'beacon' | 'dark-ghost' | 'navy';
  style?: StyleProp<ViewStyle>;
  small?: boolean;
}) {
  const gradient = variant === 'primary' ? paGradients.signal : variant === 'navy' ? paGradients.navy : null;
  const bg = variant === 'beacon' ? pa.beacon : variant === 'ghost' ? pa.surface : 'transparent';
  const border = variant === 'ghost' ? pa.line : variant === 'dark-ghost' ? 'rgba(255,255,255,0.35)' : 'transparent';
  const textColor = variant === 'beacon' || variant === 'ghost' ? pa.ink : '#fff';
  const pad = small ? 9 : 14;

  return (
    <Pressable
      onPress={onPress}
      disabled={disabled || loading}
      style={({ pressed }) => [
        btnStyles.btn,
        gradient ? btnStyles.lift : null,
        { backgroundColor: bg, borderColor: border, opacity: pressed ? 0.88 : disabled ? 0.5 : 1, transform: [{ scale: pressed ? 0.985 : 1 }] },
        style,
      ]}
    >
      {gradient ? (
        <LinearGradient colors={gradient as unknown as [string, string]} start={{ x: 0, y: 0 }} end={{ x: 1, y: 1 }} style={StyleSheet.absoluteFill} />
      ) : null}
      <View style={{ paddingVertical: pad, paddingHorizontal: small ? 16 : 22, alignItems: 'center' }}>
        {loading ? <ActivityIndicator color={textColor} /> : <Text style={[btnStyles.text, small && { fontSize: 13 }, { color: textColor }]}>{title}</Text>}
      </View>
    </Pressable>
  );
}

/** The thin blue → sky → amber → orange → red strip under the website header. */
export function PaBrandStrip({ height = 4, style }: { height?: number; style?: StyleProp<ViewStyle> }) {
  return (
    <LinearGradient
      colors={paGradients.brand as unknown as [string, string, ...string[]]}
      start={{ x: 0, y: 0 }}
      end={{ x: 1, y: 0 }}
      style={[{ height, width: '100%' }, style]}
    />
  );
}

/** Navy gradient hero card used for page headers and highlights. */
export function PaHero({ children, style }: { children: React.ReactNode; style?: StyleProp<ViewStyle> }) {
  return (
    <View style={[{ borderRadius: paRadius.md, overflow: 'hidden' }, paShadow, style]}>
      <LinearGradient colors={paGradients.navy as unknown as [string, string]} start={{ x: 0, y: 0 }} end={{ x: 1, y: 1 }} style={{ padding: 18 }}>
        {children}
      </LinearGradient>
    </View>
  );
}

export function PaInput(props: TextInputProps & { label?: string }) {
  return (
    <View style={{ marginBottom: 14 }}>
      {props.label ? <Text style={inputStyles.label}>{props.label}</Text> : null}
      <TextInput placeholderTextColor={pa.muted2} {...props} style={[inputStyles.input, props.style]} />
    </View>
  );
}

const SATS_META: Record<string, { bg: string; label: string }> = {
  red: { bg: pa.sats.red, label: 'Red' },
  orange: { bg: pa.sats.orange, label: 'Orange' },
  yellow: { bg: pa.sats.yellow, label: 'Yellow' },
  green: { bg: pa.sats.green, label: 'Green' },
};

export function PaBadge({ status, label, tone }: { status?: string; label?: string; tone?: 'go' | 'wait' | 'stop' | 'ink' }) {
  const resolved = tone ?? statusTone(status ?? '');
  const { bg, fg } = toneColors(resolved);
  return (
    <View style={[badgeStyles.badge, { backgroundColor: bg }]}>
      <Text style={[badgeStyles.text, { color: fg }]}>{label ?? headline(status ?? '')}</Text>
    </View>
  );
}

function statusTone(status: string): 'go' | 'wait' | 'stop' | 'ink' {
  const go = ['completed', 'confirmed', 'paid', 'active', 'approved', 'available', 'accepted'];
  const stop = ['cancelled', 'no_show', 'failed', 'suspended', 'rejected', 'refunded'];
  if (go.includes(status)) return 'go';
  if (stop.includes(status)) return 'stop';
  return 'wait';
}

function toneColors(tone: 'go' | 'wait' | 'stop' | 'ink') {
  switch (tone) {
    case 'go':
      return { bg: pa.goWash, fg: pa.go };
    case 'stop':
      return { bg: pa.signalWash, fg: pa.signalInk };
    case 'ink':
      return { bg: pa.ink, fg: '#fff' };
    default:
      return { bg: pa.beaconWash, fg: '#7A5C00' };
  }
}

export function PaSatsChip({ level }: { level: 'red' | 'orange' | 'yellow' | 'green' }) {
  const m = SATS_META[level];
  return (
    <View style={[badgeStyles.badge, { backgroundColor: m.bg }]}>
      <Text style={[badgeStyles.text, { color: '#fff' }]}>{m.label}</Text>
    </View>
  );
}

export function PaSectionLabel({ children, style }: { children: React.ReactNode; style?: StyleProp<TextStyle> }) {
  return <Text style={[type.label, style]}>{children}</Text>;
}

export function PaEyebrow({ children }: { children: React.ReactNode }) {
  return (
    <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8, marginBottom: 8 }}>
      <View style={{ width: 6, height: 6, borderRadius: 3, backgroundColor: pa.signal }} />
      <Text style={[type.label, { color: pa.signal }]}>{children}</Text>
    </View>
  );
}

export function PaEmptyState({ message }: { message: string }) {
  return (
    <View style={{ paddingVertical: 40, alignItems: 'center' }}>
      <Text style={{ color: pa.muted, fontFamily: paFonts.regular, fontSize: 13 }}>{message}</Text>
    </View>
  );
}

export function headline(s: string) {
  return s.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());
}

export function initials(name?: string | null) {
  if (!name) return '?';
  return name.split(' ').map((p) => p[0]).filter(Boolean).slice(0, 2).join('').toUpperCase();
}

export function PaAvatar({ name, size = 44, round = true }: { name?: string | null; size?: number; round?: boolean }) {
  return (
    <View
      style={{
        width: size,
        height: size,
        borderRadius: round ? size / 2 : paRadius.sm,
        backgroundColor: pa.navy,
        alignItems: 'center',
        justifyContent: 'center',
      }}
    >
      <Text style={{ color: pa.beacon, fontFamily: paFonts.black, fontSize: size * 0.36 }}>{initials(name)}</Text>
    </View>
  );
}

/** The 4-tile quick action grid used on every role's home screen. */
export function PaQuickAction({ number, label, onPress }: { number: string; label: string; onPress: () => void }) {
  return (
    <Pressable onPress={onPress} style={({ pressed }) => [quickStyles.tile, { opacity: pressed ? 0.7 : 1 }]}>
      <Text style={[type.num, { color: pa.signal, fontSize: 20, marginBottom: 8 }]}>{number}</Text>
      <Text style={quickStyles.label}>{label}</Text>
    </Pressable>
  );
}

/** A tappable list row with a title, subtitle and trailing badge/chevron — matches .m-row. */
export function PaRow({
  title,
  subtitle,
  right,
  onPress,
}: {
  title: string;
  subtitle?: string;
  right?: React.ReactNode;
  onPress?: () => void;
}) {
  return (
    <Pressable onPress={onPress} style={rowStyles.row}>
      <View style={{ flex: 1 }}>
        <Text style={rowStyles.title} numberOfLines={1} ellipsizeMode="tail">{title}</Text>
        {subtitle ? <Text style={rowStyles.subtitle} numberOfLines={1} ellipsizeMode="tail">{subtitle}</Text> : null}
      </View>
      {right}
    </Pressable>
  );
}

const styles = StyleSheet.create({
  card: {
    backgroundColor: pa.surface,
    borderRadius: paRadius.md,
    borderWidth: 1,
    borderColor: pa.lineSoft,
    padding: 16,
    ...paShadow,
  },
  cardDark: {
    backgroundColor: pa.navy,
    borderColor: pa.navy2,
  },
});

const btnStyles = StyleSheet.create({
  btn: {
    borderRadius: paRadius.pill,
    borderWidth: 1,
    overflow: 'hidden',
    alignItems: 'center',
    justifyContent: 'center',
  },
  lift: { shadowColor: '#D0211C', shadowOpacity: 0.22, shadowRadius: 10, shadowOffset: { width: 0, height: 5 }, elevation: 3 },
  text: { fontFamily: paFonts.bold, fontSize: 15 },
});

const inputStyles = StyleSheet.create({
  label: { fontFamily: paFonts.semibold, fontSize: 13, color: pa.inkSoft, marginBottom: 6 },
  input: {
    borderWidth: 1,
    borderColor: pa.line,
    borderRadius: paRadius.sm,
    paddingHorizontal: 14,
    paddingVertical: 13,
    fontFamily: paFonts.regular,
    fontSize: 15,
    color: pa.ink,
    backgroundColor: pa.surface,
  },
});

const badgeStyles = StyleSheet.create({
  badge: { paddingHorizontal: 10, paddingVertical: 4, borderRadius: paRadius.pill, alignSelf: 'flex-start' },
  text: { fontFamily: paFonts.bold, fontSize: 11 },
});

const quickStyles = StyleSheet.create({
  tile: {
    width: '48%',
    backgroundColor: pa.surface,
    borderWidth: 1,
    borderColor: pa.lineSoft,
    borderRadius: paRadius.md,
    padding: 16,
    marginBottom: 10,
    ...paShadow,
  },
  label: { fontFamily: paFonts.bold, fontSize: 14, color: pa.ink },
});

const rowStyles = StyleSheet.create({
  row: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    paddingVertical: 14,
    borderBottomWidth: 1,
    borderBottomColor: pa.lineSoft,
    gap: 10,
  },
  title: { fontFamily: paFonts.bold, fontSize: 14, color: pa.ink },
  subtitle: { fontFamily: paFonts.regular, fontSize: 12, color: pa.muted, marginTop: 2 },
});
