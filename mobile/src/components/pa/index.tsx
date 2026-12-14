import React from 'react';
import {
  ActivityIndicator,
  Pressable,
  ScrollView,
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
import { Feather } from '@expo/vector-icons';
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

/** Section heading — bold sentence case, like "Lab & diagnostics" in the design. */
export function PaSectionLabel({ children, style }: { children: React.ReactNode; style?: StyleProp<TextStyle> }) {
  return <Text style={[titleStyles.section, style]}>{children}</Text>;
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

const AVATAR_TONES = [pa.signal, pa.navy2, pa.go, pa.sky, '#7C3AED', '#B4520F'];

/** Colour for a person's initials circle — stable per name, like the design's DD / DM / DP / DN chips. */
export function avatarTone(name?: string | null) {
  const s = name ?? '?';
  let n = 0;
  for (let i = 0; i < s.length; i++) n = (n * 31 + s.charCodeAt(i)) >>> 0;
  return AVATAR_TONES[n % AVATAR_TONES.length];
}

export function PaAvatar({ name, size = 44, round = true, color }: { name?: string | null; size?: number; round?: boolean; color?: string }) {
  return (
    <View
      style={{
        width: size,
        height: size,
        borderRadius: round ? size / 2 : Math.round(size * 0.3),
        backgroundColor: color ?? avatarTone(name),
        alignItems: 'center',
        justifyContent: 'center',
      }}
    >
      <Text style={{ color: '#fff', fontFamily: paFonts.black, fontSize: size * 0.36 }}>{initials(name)}</Text>
    </View>
  );
}

export type PaIcon = keyof typeof Feather.glyphMap;
export type PaTone = 'red' | 'blue' | 'amber' | 'green' | 'navy' | 'violet' | 'grey';

/** Tint pairs for icon tiles: soft wash background + strong glyph colour. */
export const PA_TONES: Record<PaTone, { bg: string; fg: string }> = {
  red: { bg: '#FDECEC', fg: '#D0211C' },
  blue: { bg: '#EAF1FE', fg: '#2563EB' },
  amber: { bg: '#FFF4D6', fg: '#C98A00' },
  green: { bg: '#E3F6EE', fg: '#12805C' },
  navy: { bg: '#E7ECF6', fg: '#0A1F4D' },
  violet: { bg: '#F1ECFE', fg: '#7C3AED' },
  grey: { bg: '#F1F3F7', fg: '#475467' },
};

/** Rounded-square icon with a soft tint — the icon used on every list row and tile in the design. */
export function PaIconTile({ icon, tone = 'blue', size = 44 }: { icon: PaIcon; tone?: PaTone; size?: number }) {
  const t = PA_TONES[tone];
  return (
    <View style={{ width: size, height: size, borderRadius: Math.round(size * 0.3), backgroundColor: t.bg, alignItems: 'center', justifyContent: 'center' }}>
      <Feather name={icon} size={Math.round(size * 0.45)} color={t.fg} />
    </View>
  );
}

/** Big bold page title ("My health record", "Find care", "Pharmacy"), with optional subtitle and right slot. */
export function PaTitle({ title, subtitle, right, style }: { title: string; subtitle?: string; right?: React.ReactNode; style?: StyleProp<ViewStyle> }) {
  return (
    <View style={[{ flexDirection: 'row', alignItems: 'center', marginBottom: 14 }, style]}>
      <View style={{ flex: 1 }}>
        <Text style={titleStyles.title}>{title}</Text>
        {subtitle ? <Text style={titleStyles.sub}>{subtitle}</Text> : null}
      </View>
      {right}
    </View>
  );
}

/** Section heading inside a page ("Lab & diagnostics", "How can we help today?"). */
export function PaSection({ title, action, onAction, style }: { title: string; action?: string; onAction?: () => void; style?: StyleProp<ViewStyle> }) {
  return (
    <View style={[{ flexDirection: 'row', alignItems: 'center', marginTop: 20, marginBottom: 10 }, style]}>
      <Text style={titleStyles.section}>{title}</Text>
      {action && onAction ? (
        <Pressable onPress={onAction} hitSlop={8}>
          <Text style={titleStyles.action}>{action}</Text>
        </Pressable>
      ) : null}
    </View>
  );
}

/** Pill search field. Pass `onPress` to make it a button that opens a search screen. */
export function PaSearchBar({
  value,
  onChangeText,
  placeholder = 'Search',
  onPress,
  style,
  autoFocus,
}: {
  value?: string;
  onChangeText?: (t: string) => void;
  placeholder?: string;
  onPress?: () => void;
  style?: StyleProp<ViewStyle>;
  autoFocus?: boolean;
}) {
  const inner = (
    <>
      <Feather name="search" size={18} color={pa.muted} />
      {onPress ? (
        <Text style={[searchStyles.input, { color: pa.muted2 }]} numberOfLines={1}>{placeholder}</Text>
      ) : (
        <TextInput
          value={value}
          onChangeText={onChangeText}
          placeholder={placeholder}
          placeholderTextColor={pa.muted2}
          style={searchStyles.input}
          autoFocus={autoFocus}
          returnKeyType="search"
        />
      )}
      {!onPress && value ? (
        <Pressable onPress={() => onChangeText?.('')} hitSlop={8}>
          <Feather name="x-circle" size={16} color={pa.muted2} />
        </Pressable>
      ) : null}
    </>
  );
  return onPress ? (
    <Pressable onPress={onPress} style={({ pressed }) => [searchStyles.bar, pressed && { opacity: 0.85 }, style]} accessibilityRole="search">
      {inner}
    </Pressable>
  ) : (
    <View style={[searchStyles.bar, style]}>{inner}</View>
  );
}

/** Horizontal filter pills — the selected one is solid navy (All doctors / GP / Paediatrics …). */
export function PaChips<T extends string | number>({
  options,
  value,
  onChange,
  style,
}: {
  options: { value: T; label: string }[];
  value: T;
  onChange: (v: T) => void;
  style?: StyleProp<ViewStyle>;
}) {
  return (
    <ScrollView horizontal showsHorizontalScrollIndicator={false} style={[{ flexGrow: 0 }, style]} contentContainerStyle={{ gap: 8, paddingRight: 8 }}>
      {options.map((o) => {
        const on = o.value === value;
        return (
          <Pressable key={String(o.value)} onPress={() => onChange(o.value)} style={[chipStyles.chip, on && chipStyles.on]}>
            <Text style={[chipStyles.text, on && { color: '#fff' }]}>{o.label}</Text>
          </Pressable>
        );
      })}
    </ScrollView>
  );
}

/** Small time / option chip; `active` is solid navy, the rest light grey (doctor slot chips). */
export function PaSlot({ label, active, onPress }: { label: string; active?: boolean; onPress?: () => void }) {
  return (
    <Pressable onPress={onPress} disabled={!onPress} style={[chipStyles.slot, active && chipStyles.on]}>
      <Text style={[chipStyles.slotText, active && { color: '#fff' }]}>{label}</Text>
    </Pressable>
  );
}

/** Gradient call-to-action card (red "Emergency triage", navy highlights). */
export function PaBanner({
  title,
  subtitle,
  icon = 'alert-triangle',
  onPress,
  tone = 'signal',
  style,
  right,
}: {
  title: string;
  subtitle?: string;
  icon?: PaIcon;
  onPress?: () => void;
  tone?: 'signal' | 'navy';
  style?: StyleProp<ViewStyle>;
  right?: React.ReactNode;
}) {
  const colors = tone === 'navy' ? paGradients.navy : (['#E0362F', '#B5150F'] as const);
  return (
    <Pressable onPress={onPress} disabled={!onPress} style={({ pressed }) => [bannerStyles.wrap, tone === 'signal' ? bannerStyles.redLift : paShadow, pressed && { opacity: 0.92 }, style]} accessibilityRole={onPress ? 'button' : undefined}>
      <LinearGradient colors={colors as unknown as [string, string]} start={{ x: 0, y: 0 }} end={{ x: 1, y: 1 }} style={bannerStyles.inner}>
        <View style={bannerStyles.icon}>
          <Feather name={icon} size={22} color="#fff" />
        </View>
        <View style={{ flex: 1 }}>
          <Text style={bannerStyles.title}>{title}</Text>
          {subtitle ? <Text style={bannerStyles.sub}>{subtitle}</Text> : null}
        </View>
        {right ?? (onPress ? <Feather name="chevron-right" size={20} color="rgba(255,255,255,0.85)" /> : null)}
      </LinearGradient>
    </Pressable>
  );
}

/** Square-ish service tile with an icon tile and a bold two-line label ("See a doctor now"). */
export function PaTile({ icon, tone, label, onPress, style }: { icon: PaIcon; tone: PaTone; label: string; onPress: () => void; style?: StyleProp<ViewStyle> }) {
  return (
    <Pressable onPress={onPress} style={({ pressed }) => [tileStyles.tile, pressed && { transform: [{ scale: 0.98 }], opacity: 0.9 }, style]} accessibilityRole="button" accessibilityLabel={label}>
      <PaIconTile icon={icon} tone={tone} size={42} />
      <Text style={tileStyles.label} numberOfLines={2}>{label}</Text>
    </Pressable>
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

/**
 * A list row: optional icon tile, title, subtitle and a trailing badge/chevron.
 * `card` makes it a stand-alone white card (the design's list items); without
 * it the row is a divider row for use inside a PaCard.
 */
export function PaRow({
  title,
  subtitle,
  right,
  onPress,
  icon,
  tone = 'blue',
  card,
  chevron,
  style,
}: {
  title: string;
  subtitle?: string;
  right?: React.ReactNode;
  onPress?: () => void;
  icon?: PaIcon;
  tone?: PaTone;
  card?: boolean;
  chevron?: boolean;
  style?: StyleProp<ViewStyle>;
}) {
  return (
    <Pressable onPress={onPress} disabled={!onPress} style={({ pressed }) => [card ? rowStyles.card : rowStyles.row, pressed && onPress ? { opacity: 0.75 } : null, style]}>
      {icon ? <PaIconTile icon={icon} tone={tone} size={card ? 42 : 38} /> : null}
      <View style={{ flex: 1 }}>
        <Text style={rowStyles.title} numberOfLines={1} ellipsizeMode="tail">{title}</Text>
        {subtitle ? <Text style={rowStyles.subtitle} numberOfLines={1} ellipsizeMode="tail">{subtitle}</Text> : null}
      </View>
      {right}
      {(chevron ?? (!right && !!onPress)) ? <Feather name="chevron-right" size={18} color={pa.muted2} /> : null}
    </Pressable>
  );
}

const styles = StyleSheet.create({
  card: {
    backgroundColor: pa.surface,
    borderRadius: paRadius.md,
    borderWidth: 1,
    borderColor: pa.line,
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
    gap: 12,
  },
  card: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 12,
    backgroundColor: pa.surface,
    borderRadius: 16,
    borderWidth: 1,
    borderColor: pa.line,
    paddingVertical: 13,
    paddingHorizontal: 14,
    marginBottom: 10,
    ...paShadow,
    shadowOpacity: 0.05,
  },
  title: { fontFamily: paFonts.bold, fontSize: 15, color: pa.ink },
  subtitle: { fontFamily: paFonts.regular, fontSize: 12, color: pa.muted, marginTop: 2 },
});

const titleStyles = StyleSheet.create({
  title: { fontFamily: paFonts.black, fontSize: 27, letterSpacing: -0.6, color: pa.ink },
  sub: { fontFamily: paFonts.regular, fontSize: 13, color: pa.muted, marginTop: 2 },
  section: { flex: 1, fontFamily: paFonts.black, fontSize: 16, letterSpacing: -0.2, color: pa.ink },
  action: { fontFamily: paFonts.bold, fontSize: 13, color: pa.signal },
});

const searchStyles = StyleSheet.create({
  bar: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
    backgroundColor: pa.surface,
    borderWidth: 1,
    borderColor: pa.line,
    borderRadius: 999,
    paddingHorizontal: 16,
    height: 48,
    ...paShadow,
    shadowOpacity: 0.04,
  },
  input: { flex: 1, fontFamily: paFonts.medium, fontSize: 14, color: pa.ink, paddingVertical: 0 },
});

const chipStyles = StyleSheet.create({
  chip: { borderWidth: 1, borderColor: pa.line, backgroundColor: pa.surface, borderRadius: 999, paddingHorizontal: 15, paddingVertical: 9 },
  on: { backgroundColor: pa.ink, borderColor: pa.ink },
  text: { fontFamily: paFonts.bold, fontSize: 13, color: pa.ink },
  slot: { backgroundColor: '#F1F3F7', borderRadius: 999, paddingHorizontal: 12, paddingVertical: 7, borderWidth: 1, borderColor: '#F1F3F7' },
  slotText: { fontFamily: paFonts.bold, fontSize: 12, color: pa.ink },
});

const bannerStyles = StyleSheet.create({
  wrap: { borderRadius: 20, overflow: 'hidden' },
  redLift: { shadowColor: '#D0211C', shadowOpacity: 0.28, shadowRadius: 16, shadowOffset: { width: 0, height: 8 }, elevation: 5 },
  inner: { flexDirection: 'row', alignItems: 'center', gap: 14, paddingVertical: 18, paddingHorizontal: 18 },
  icon: { width: 48, height: 48, borderRadius: 14, backgroundColor: 'rgba(255,255,255,0.2)', alignItems: 'center', justifyContent: 'center' },
  title: { fontFamily: paFonts.black, fontSize: 17, color: '#fff' },
  sub: { fontFamily: paFonts.medium, fontSize: 12.5, lineHeight: 17, color: 'rgba(255,255,255,0.9)', marginTop: 3 },
});

const tileStyles = StyleSheet.create({
  tile: {
    flex: 1,
    minHeight: 112,
    backgroundColor: pa.surface,
    borderRadius: 18,
    borderWidth: 1,
    borderColor: pa.line,
    padding: 13,
    justifyContent: 'space-between',
    ...paShadow,
    shadowOpacity: 0.05,
  },
  label: { fontFamily: paFonts.bold, fontSize: 13.5, lineHeight: 17, color: pa.ink, marginTop: 12 },
});

/**
 * Soft blue-to-paper wash behind the top of a home screen (the design's
 * pastel backdrop). Put it as the first child of the scroll content.
 */
export function PaWash({ height = 280 }: { height?: number }) {
  return (
    <LinearGradient
      pointerEvents="none"
      colors={['#E6EDFC', '#F5F7FB']}
      style={{ position: 'absolute', top: 0, left: 0, right: 0, height }}
    />
  );
}
