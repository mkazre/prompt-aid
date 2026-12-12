import React, { useCallback, useEffect, useRef, useState } from 'react';
import {
  ActivityIndicator,
  Alert,
  KeyboardAvoidingView,
  Linking,
  Modal,
  Platform,
  Pressable,
  RefreshControl,
  ScrollView,
  StyleProp,
  StyleSheet,
  Text,
  TextInput,
  TextInputProps,
  View,
  ViewStyle,
} from 'react-native';
import { Feather } from '@expo/vector-icons';
import * as Location from 'expo-location';
import { useFocusEffect } from '@react-navigation/native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { api, apiErrorMessage } from '../../api/client';
import { PaBrandStrip } from '../../components/pa';
import { pa, paFonts, paRadius, paShadow } from '../../theme';

/* ------------------------------------------------------------------ */
/* Formatting                                                          */
/* ------------------------------------------------------------------ */

export function money(n?: number | null, decimals = 0) {
  if (n === null || n === undefined || Number.isNaN(n)) return '—';
  const v = Math.abs(n).toFixed(decimals).replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
  return (n < 0 ? '-R' : 'R') + v;
}

const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
const DAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

function parse(d?: string | null): Date | null {
  if (!d) return null;
  const x = /^\d{4}-\d{2}-\d{2}$/.test(d) ? new Date(d + 'T00:00:00') : new Date(d);
  return Number.isNaN(x.getTime()) ? null : x;
}

export const pad2 = (n: number) => String(n).padStart(2, '0');

export function hhmm(d?: string | null) {
  const x = parse(d);
  return x ? `${pad2(x.getHours())}:${pad2(x.getMinutes())}` : '';
}

export function day(d?: string | null) {
  const x = parse(d);
  if (!x) return '';
  const today = new Date();
  const t0 = new Date(today.getFullYear(), today.getMonth(), today.getDate()).getTime();
  const x0 = new Date(x.getFullYear(), x.getMonth(), x.getDate()).getTime();
  const diff = Math.round((x0 - t0) / 86400000);
  if (diff === 0) return 'Today';
  if (diff === -1) return 'Yesterday';
  if (diff === 1) return 'Tomorrow';
  return `${DAYS[x.getDay()]} ${x.getDate()} ${MONTHS[x.getMonth()]}${x.getFullYear() !== today.getFullYear() ? ' ' + x.getFullYear() : ''}`;
}

export function when(d?: string | null) {
  const x = parse(d);
  if (!x) return '';
  return `${day(d)} · ${hhmm(d)}`;
}

export function ago(d?: string | null) {
  const x = parse(d);
  if (!x) return '';
  const s = Math.max(0, (Date.now() - x.getTime()) / 1000);
  if (s < 60) return 'just now';
  if (s < 3600) return `${Math.floor(s / 60)} min ago`;
  if (s < 86400) return `${Math.floor(s / 3600)} h ago`;
  return day(d);
}

export function ymd(x: Date) {
  return `${x.getFullYear()}-${pad2(x.getMonth() + 1)}-${pad2(x.getDate())}`;
}

export function minutesLabel(m?: number | null) {
  if (!m) return '0h00';
  return `${Math.floor(m / 60)}h${pad2(m % 60)}`;
}

/* ------------------------------------------------------------------ */
/* Data                                                                */
/* ------------------------------------------------------------------ */

/** Load on focus, pull-to-refresh, and a friendly error state. */
export function useLoad<T>(path: string | null, params?: Record<string, unknown>) {
  const [data, setData] = useState<T | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [refreshing, setRefreshing] = useState(false);
  const key = JSON.stringify(params ?? {});
  const alive = useRef(true);

  const load = useCallback(
    async (pull = false) => {
      if (!path) return;
      if (pull) setRefreshing(true);
      try {
        const { data: d } = await api.get<T>(path, { params });
        if (alive.current) {
          setData(d);
          setError(null);
        }
      } catch (e) {
        if (alive.current) setError(apiErrorMessage(e, 'Could not load this. Pull down to try again.'));
      } finally {
        if (alive.current) setRefreshing(false);
      }
    },
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [path, key],
  );

  useEffect(() => {
    alive.current = true;
    return () => {
      alive.current = false;
    };
  }, []);

  useFocusEffect(
    useCallback(() => {
      load();
    }, [load]),
  );

  return { data, setData, error, refreshing, reload: load };
}

/** POST/PUT/DELETE with a spinner flag and an alert on failure. Returns the response data or null. */
export function useAction() {
  const [busy, setBusy] = useState<string | null>(null);
  const run = useCallback(async <R = any,>(key: string, fn: () => Promise<{ data: R }>, okTitle?: string): Promise<R | null> => {
    setBusy(key);
    try {
      const { data } = await fn();
      const msg = (data as any)?.message;
      if (okTitle !== undefined && msg) Alert.alert(okTitle, msg);
      return data;
    } catch (e) {
      Alert.alert('Not done', apiErrorMessage(e));
      return null;
    } finally {
      setBusy(null);
    }
  }, []);
  return { busy, run };
}

/** Open a short-lived signed link (payslip, invoice, chat file) in the browser / PDF viewer. */
export async function openSigned(path: string, params?: Record<string, unknown>) {
  try {
    const { data } = await api.get<{ url: string }>(path, { params });
    await Linking.openURL(data.url);
  } catch (e) {
    Alert.alert('Could not open', apiErrorMessage(e));
  }
}

export type Fix = { lat: number; lng: number; accuracy: number | null };

/** Current GPS fix, asking for permission the first time. Null when refused or unavailable. */
export async function gpsFix(): Promise<Fix | null> {
  try {
    const perm = await Location.requestForegroundPermissionsAsync();
    if (!perm.granted) {
      Alert.alert('Location needed', 'Allow location so your check-in can be verified. You can change this in your phone settings.');
      return null;
    }
    const pos = await Promise.race([
      Location.getCurrentPositionAsync({ accuracy: Location.Accuracy.High }),
      new Promise<null>((r) => setTimeout(() => r(null), 15000)),
    ]);
    if (!pos) {
      const last = await Location.getLastKnownPositionAsync();
      if (!last) {
        Alert.alert('No GPS signal', 'We could not get your location. Move outside or near a window and try again.');
        return null;
      }
      return { lat: last.coords.latitude, lng: last.coords.longitude, accuracy: last.coords.accuracy ?? null };
    }
    return { lat: pos.coords.latitude, lng: pos.coords.longitude, accuracy: pos.coords.accuracy ?? null };
  } catch {
    Alert.alert('No GPS signal', 'We could not get your location. Please try again.');
    return null;
  }
}

/* ------------------------------------------------------------------ */
/* Layout                                                              */
/* ------------------------------------------------------------------ */

/** Tab-root page: brand strip, big title, optional right action, pull-to-refresh body. */
export function Page({
  title,
  subtitle,
  right,
  children,
  refreshing,
  onRefresh,
  scroll = true,
}: {
  title: string;
  subtitle?: string;
  right?: React.ReactNode;
  children: React.ReactNode;
  refreshing?: boolean;
  onRefresh?: () => void;
  scroll?: boolean;
}) {
  const insets = useSafeAreaInsets();
  const head = (
    <View style={[k.head, { paddingTop: insets.top + 10 }]}>
      <View style={{ flex: 1 }}>
        <Text style={k.title}>{title}</Text>
        {subtitle ? <Text style={k.subtitle}>{subtitle}</Text> : null}
      </View>
      {right}
    </View>
  );
  return (
    <View style={{ flex: 1, backgroundColor: pa.paper }}>
      <View style={{ position: 'absolute', top: 0, left: 0, right: 0, zIndex: 2 }}>
        <PaBrandStrip height={3} />
      </View>
      {head}
      {scroll ? (
        <ScrollView
          contentContainerStyle={{ padding: 16, paddingBottom: 40 }}
          keyboardShouldPersistTaps="handled"
          refreshControl={onRefresh ? <RefreshControl refreshing={!!refreshing} onRefresh={onRefresh} tintColor={pa.signal} colors={[pa.signal]} /> : undefined}
        >
          {children}
        </ScrollView>
      ) : (
        <View style={{ flex: 1 }}>{children}</View>
      )}
    </View>
  );
}

export function Loading({ error, onRetry }: { error?: string | null; onRetry?: () => void }) {
  return (
    <View style={{ paddingVertical: 50, alignItems: 'center', gap: 12 }}>
      {error ? (
        <>
          <Feather name="wifi-off" size={22} color={pa.muted2} />
          <Text style={[k.muted, { textAlign: 'center', paddingHorizontal: 20 }]}>{error}</Text>
          {onRetry ? <Text style={k.link} onPress={onRetry}>Try again</Text> : null}
        </>
      ) : (
        <ActivityIndicator color={pa.signal} />
      )}
    </View>
  );
}

export function Card({ children, style, onPress }: { children: React.ReactNode; style?: StyleProp<ViewStyle>; onPress?: () => void }) {
  if (onPress) {
    return (
      <Pressable onPress={onPress} style={({ pressed }) => [k.card, pressed && { opacity: 0.92, transform: [{ scale: 0.995 }] }, style]}>
        {children}
      </Pressable>
    );
  }
  return <View style={[k.card, style]}>{children}</View>;
}

export function Section({ title, right, children }: { title: string; right?: React.ReactNode; children?: React.ReactNode }) {
  return (
    <View style={{ marginTop: 18 }}>
      <View style={k.sectionHead}>
        <Text style={k.section}>{title}</Text>
        {right}
      </View>
      {children}
    </View>
  );
}

export function Empty({ icon = 'inbox', text }: { icon?: keyof typeof Feather.glyphMap; text: string }) {
  return (
    <View style={k.empty}>
      <Feather name={icon} size={20} color={pa.muted2} />
      <Text style={[k.muted, { textAlign: 'center' }]}>{text}</Text>
    </View>
  );
}

export function Segmented<T extends string>({ value, options, onChange, style }: { value: T; options: { key: T; label: string; badge?: number }[]; onChange: (v: T) => void; style?: StyleProp<ViewStyle> }) {
  return (
    <View style={[k.seg, style]}>
      {options.map((o) => {
        const on = o.key === value;
        return (
          <Pressable key={o.key} onPress={() => onChange(o.key)} style={[k.segItem, on && k.segOn]}>
            <Text style={[k.segText, on && k.segTextOn]} numberOfLines={1}>{o.label}</Text>
            {o.badge ? (
              <View style={k.badgeDot}>
                <Text style={k.badgeDotText}>{o.badge > 99 ? '99+' : o.badge}</Text>
              </View>
            ) : null}
          </Pressable>
        );
      })}
    </View>
  );
}

export function Chips<T extends string | number>({ value, options, onChange, wrap = true }: { value: T | null; options: { key: T; label: string }[]; onChange: (v: T) => void; wrap?: boolean }) {
  const ref = useRef<ScrollView>(null);
  const xs = useRef<Record<string, number>>({});
  const scrolled = useRef(false);
  const body = options.map((o) => {
    const on = o.key === value;
    return (
      <Pressable
        key={String(o.key)}
        onPress={() => onChange(o.key)}
        onLayout={wrap ? undefined : (e) => {
          xs.current[String(o.key)] = e.nativeEvent.layout.x;
          // Start a long horizontal row (e.g. dates) at the selected chip.
          if (!scrolled.current && on) {
            scrolled.current = true;
            ref.current?.scrollTo({ x: Math.max(0, e.nativeEvent.layout.x - 24), animated: false });
          }
        }}
        style={[k.chip, on && k.chipOn]}
      >
        <Text style={[k.chipText, on && k.chipTextOn]}>{o.label}</Text>
      </Pressable>
    );
  });
  if (!wrap) {
    return (
      <ScrollView ref={ref} horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 8, paddingRight: 8 }}>
        {body}
      </ScrollView>
    );
  }
  return <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>{body}</View>;
}

export function Pill({ text, tone = 'muted', color }: { text: string; tone?: 'go' | 'wait' | 'stop' | 'info' | 'muted' | 'ink'; color?: string | null }) {
  const map = {
    go: [pa.goWash, pa.go],
    wait: [pa.beaconWash, '#8A6100'],
    stop: [pa.signalWash, pa.signalInk],
    info: [pa.infoWash, pa.info],
    muted: [pa.lineSoft, pa.muted],
    ink: [pa.navy, '#fff'],
  } as const;
  const [bg, fg] = map[tone];
  return (
    <View style={[k.pill, { backgroundColor: bg }]}>
      {color && /^#[0-9a-f]{3,8}$/i.test(color) ? <View style={[k.pillDot, { backgroundColor: color }]} /> : null}
      <Text style={[k.pillText, { color: fg }]} numberOfLines={1}>{text}</Text>
    </View>
  );
}

/** Map Filament colour names / server tones to a pill tone. */
export function toneOf(c?: string | null): 'go' | 'wait' | 'stop' | 'info' | 'muted' {
  switch (c) {
    case 'success':
    case 'green':
    case 'go':
      return 'go';
    case 'wait':
    case 'warning':
    case 'amber':
    case 'yellow':
      return 'wait';
    case 'danger':
    case 'red':
    case 'stop':
      return 'stop';
    case 'info':
    case 'primary':
    case 'blue':
      return 'info';
    default:
      return 'muted';
  }
}

export function Field(props: TextInputProps & { label?: string; hint?: string }) {
  return (
    <View style={{ marginBottom: 12 }}>
      {props.label ? <Text style={k.label}>{props.label}</Text> : null}
      <TextInput placeholderTextColor={pa.muted2} {...props} style={[k.input, props.multiline && { minHeight: 84, textAlignVertical: 'top' }, props.style]} />
      {props.hint ? <Text style={[k.small, { marginTop: 4 }]}>{props.hint}</Text> : null}
    </View>
  );
}

export function Btn({
  title,
  onPress,
  tone = 'primary',
  icon,
  busy,
  disabled,
  style,
  small,
}: {
  title: string;
  onPress: () => void;
  tone?: 'primary' | 'ghost' | 'navy' | 'go' | 'danger';
  icon?: keyof typeof Feather.glyphMap;
  busy?: boolean;
  disabled?: boolean;
  style?: StyleProp<ViewStyle>;
  small?: boolean;
}) {
  const bg = tone === 'primary' ? pa.signal : tone === 'navy' ? pa.navy : tone === 'go' ? pa.go : tone === 'danger' ? pa.signalWash : pa.surface;
  const fg = tone === 'ghost' ? pa.ink : tone === 'danger' ? pa.signalInk : '#fff';
  return (
    <Pressable
      onPress={onPress}
      disabled={disabled || busy}
      style={({ pressed }) => [
        k.btn,
        small && { paddingVertical: 8, paddingHorizontal: 14 },
        { backgroundColor: bg, borderColor: tone === 'ghost' ? pa.line : bg, opacity: disabled ? 0.5 : pressed ? 0.88 : 1 },
        style,
      ]}
    >
      {busy ? (
        <ActivityIndicator color={fg} size="small" />
      ) : (
        <>
          {icon ? <Feather name={icon} size={small ? 14 : 16} color={fg} /> : null}
          <Text style={[k.btnText, small && { fontSize: 13 }, { color: fg }]}>{title}</Text>
        </>
      )}
    </Pressable>
  );
}

export function IconBtn({ icon, onPress, badge, label }: { icon: keyof typeof Feather.glyphMap; onPress: () => void; badge?: number; label?: string }) {
  return (
    <Pressable onPress={onPress} hitSlop={8} accessibilityLabel={label} style={({ pressed }) => [k.iconBtn, pressed && { opacity: 0.7 }]}>
      <Feather name={icon} size={18} color={pa.ink} />
      {badge ? (
        <View style={[k.badgeDot, { position: 'absolute', top: -4, right: -4 }]}>
          <Text style={k.badgeDotText}>{badge > 9 ? '9+' : badge}</Text>
        </View>
      ) : null}
    </Pressable>
  );
}

/** Bottom sheet modal for short forms (check-out, log a call, request leave …). */
export function Sheet({ visible, title, onClose, children, footer }: { visible: boolean; title: string; onClose: () => void; children: React.ReactNode; footer?: React.ReactNode }) {
  const insets = useSafeAreaInsets();
  return (
    <Modal visible={visible} transparent animationType="slide" onRequestClose={onClose}>
      <KeyboardAvoidingView style={{ flex: 1 }} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
        <Pressable style={k.backdrop} onPress={onClose} />
        <View style={[k.sheet, { paddingBottom: Math.max(insets.bottom, 14) }]}>
          <View style={k.grabber} />
          <View style={k.sheetHead}>
            <Text style={k.sheetTitle}>{title}</Text>
            <Pressable onPress={onClose} hitSlop={10}>
              <Feather name="x" size={20} color={pa.muted} />
            </Pressable>
          </View>
          <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ paddingHorizontal: 18, paddingBottom: 8 }} style={{ maxHeight: 520 }}>
            {children}
          </ScrollView>
          {footer ? <View style={{ paddingHorizontal: 18, paddingTop: 10 }}>{footer}</View> : null}
        </View>
      </KeyboardAvoidingView>
    </Modal>
  );
}

/**
 * JS-only date / time chooser (no native picker, so it works in every
 * installed build): day chips for the next two weeks, then time chips.
 * `value` is "YYYY-MM-DD HH:mm" (or "YYYY-MM-DD" when `time` is false).
 */
export function WhenPicker({ value, onChange, days = 14, past = 0, time = true, times }: { value: string; onChange: (v: string) => void; days?: number; past?: number; time?: boolean; times?: string[] }) {
  const [d, t] = value.split(' ');
  const list: { key: string; label: string }[] = [];
  const now = new Date();
  for (let i = -past; i < days; i++) {
    const x = new Date(now.getFullYear(), now.getMonth(), now.getDate() + i);
    const key = ymd(x);
    list.push({ key, label: i === 0 ? 'Today' : i === 1 ? 'Tomorrow' : i === -1 ? 'Yesterday' : `${DAYS[x.getDay()]} ${x.getDate()} ${MONTHS[x.getMonth()]}` });
  }
  const slots = times ?? ['07:30', '08:00', '09:00', '10:00', '11:00', '12:00', '13:00', '14:00', '15:00', '16:00', '17:00', '18:00'];
  return (
    <View style={{ gap: 10 }}>
      <Chips wrap={false} value={d ?? null} options={list} onChange={(x) => onChange(time ? `${x} ${t ?? '09:00'}` : x)} />
      {time ? <Chips wrap={false} value={t ?? null} options={slots.map((s) => ({ key: s, label: s }))} onChange={(x) => onChange(`${d ?? ymd(now)} ${x}`)} /> : null}
    </View>
  );
}

export function Row({ icon, title, sub, right, onPress, danger }: { icon?: keyof typeof Feather.glyphMap; title: string; sub?: string | null; right?: React.ReactNode; onPress?: () => void; danger?: boolean }) {
  return (
    <Pressable onPress={onPress} disabled={!onPress} style={({ pressed }) => [k.row, pressed && onPress && { backgroundColor: pa.surface2 }]}>
      {icon ? (
        <View style={[k.rowIcon, danger && { backgroundColor: pa.signalWash }]}>
          <Feather name={icon} size={16} color={danger ? pa.signal : pa.navy} />
        </View>
      ) : null}
      <View style={{ flex: 1 }}>
        <Text style={[k.rowTitle, danger && { color: pa.signal }]} numberOfLines={1}>{title}</Text>
        {sub ? <Text style={k.rowSub} numberOfLines={2}>{sub}</Text> : null}
      </View>
      {right ?? (onPress ? <Feather name="chevron-right" size={18} color={pa.muted2} /> : null)}
    </Pressable>
  );
}

export function Stat({ label, value, sub, tone }: { label: string; value: string; sub?: string; tone?: 'go' | 'stop' | 'wait' }) {
  const c = tone === 'go' ? pa.go : tone === 'stop' ? pa.signal : tone === 'wait' ? '#8A6100' : pa.ink;
  return (
    <View style={k.stat}>
      <Text style={k.statLabel} numberOfLines={1}>{label}</Text>
      <Text style={[k.statValue, { color: c }]} numberOfLines={1} adjustsFontSizeToFit>{value}</Text>
      {sub ? <Text style={k.small} numberOfLines={1}>{sub}</Text> : null}
    </View>
  );
}

export function Bar({ pct, color = pa.signal }: { pct: number; color?: string }) {
  return (
    <View style={k.bar}>
      <View style={[k.barFill, { width: `${Math.max(0, Math.min(100, pct))}%`, backgroundColor: color }]} />
    </View>
  );
}

export const k = StyleSheet.create({
  head: { flexDirection: 'row', alignItems: 'flex-end', gap: 10, paddingHorizontal: 18, paddingBottom: 8, backgroundColor: pa.paper },
  title: { fontFamily: paFonts.black, fontSize: 26, letterSpacing: -0.5, color: pa.ink },
  subtitle: { fontFamily: paFonts.medium, fontSize: 13, color: pa.muted, marginTop: 2 },
  card: { backgroundColor: pa.surface, borderRadius: paRadius.md, borderWidth: 1, borderColor: pa.lineSoft, padding: 16, marginBottom: 10, ...paShadow },
  sectionHead: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginBottom: 8 },
  section: { fontFamily: paFonts.bold, fontSize: 12, letterSpacing: 0.9, textTransform: 'uppercase', color: pa.muted },
  muted: { fontFamily: paFonts.regular, fontSize: 13, color: pa.muted, lineHeight: 19 },
  small: { fontFamily: paFonts.regular, fontSize: 12, color: pa.muted },
  strong: { fontFamily: paFonts.bold, fontSize: 15, color: pa.ink },
  body: { fontFamily: paFonts.regular, fontSize: 14, color: pa.inkSoft, lineHeight: 20 },
  link: { fontFamily: paFonts.bold, fontSize: 13, color: pa.signal },
  empty: { alignItems: 'center', gap: 8, paddingVertical: 26, paddingHorizontal: 20, backgroundColor: pa.surface, borderRadius: paRadius.md, borderWidth: 1, borderColor: pa.lineSoft, borderStyle: 'dashed' },
  seg: { flexDirection: 'row', backgroundColor: pa.lineSoft, borderRadius: 999, padding: 4 },
  segItem: { flex: 1, flexDirection: 'row', gap: 6, paddingVertical: 9, borderRadius: 999, alignItems: 'center', justifyContent: 'center' },
  segOn: { backgroundColor: pa.surface, shadowColor: pa.ink, shadowOpacity: 0.08, shadowRadius: 6, shadowOffset: { width: 0, height: 2 }, elevation: 2 },
  segText: { fontFamily: paFonts.semibold, fontSize: 13, color: pa.muted },
  segTextOn: { fontFamily: paFonts.bold, color: pa.ink },
  badgeDot: { minWidth: 18, height: 18, paddingHorizontal: 5, borderRadius: 9, backgroundColor: pa.signal, alignItems: 'center', justifyContent: 'center' },
  badgeDotText: { fontFamily: paFonts.bold, fontSize: 10, color: '#fff' },
  chip: { borderWidth: 1, borderColor: pa.line, backgroundColor: pa.surface, borderRadius: 999, paddingHorizontal: 13, paddingVertical: 7 },
  chipOn: { backgroundColor: pa.navy, borderColor: pa.navy },
  chipText: { fontFamily: paFonts.medium, fontSize: 13, color: pa.ink },
  chipTextOn: { color: '#fff', fontFamily: paFonts.bold },
  pill: { flexDirection: 'row', alignItems: 'center', gap: 5, alignSelf: 'flex-start', paddingHorizontal: 9, paddingVertical: 3, borderRadius: 999, maxWidth: 200 },
  pillDot: { width: 7, height: 7, borderRadius: 4 },
  pillText: { fontFamily: paFonts.bold, fontSize: 11 },
  label: { fontFamily: paFonts.semibold, fontSize: 13, color: pa.inkSoft, marginBottom: 6 },
  input: { borderWidth: 1, borderColor: pa.line, borderRadius: paRadius.sm, backgroundColor: pa.surface, paddingHorizontal: 13, paddingVertical: 11, fontFamily: paFonts.regular, fontSize: 15, color: pa.ink },
  btn: { flexDirection: 'row', gap: 7, alignItems: 'center', justifyContent: 'center', paddingVertical: 12, paddingHorizontal: 18, borderRadius: 999, borderWidth: 1 },
  btnText: { fontFamily: paFonts.bold, fontSize: 14 },
  iconBtn: { width: 40, height: 40, borderRadius: 20, backgroundColor: pa.surface, borderWidth: 1, borderColor: pa.line, alignItems: 'center', justifyContent: 'center' },
  backdrop: { flex: 1, backgroundColor: 'rgba(11,27,63,0.45)' },
  sheet: { backgroundColor: pa.surface, borderTopLeftRadius: paRadius.lg, borderTopRightRadius: paRadius.lg },
  grabber: { alignSelf: 'center', width: 40, height: 4, borderRadius: 2, backgroundColor: pa.line, marginTop: 8 },
  sheetHead: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', paddingHorizontal: 18, paddingVertical: 12 },
  sheetTitle: { fontFamily: paFonts.black, fontSize: 18, color: pa.ink },
  row: { flexDirection: 'row', alignItems: 'center', gap: 12, paddingVertical: 12, paddingHorizontal: 4, borderBottomWidth: StyleSheet.hairlineWidth, borderBottomColor: pa.line },
  rowIcon: { width: 34, height: 34, borderRadius: 10, backgroundColor: pa.infoWash, alignItems: 'center', justifyContent: 'center' },
  rowTitle: { fontFamily: paFonts.semibold, fontSize: 15, color: pa.ink },
  rowSub: { fontFamily: paFonts.regular, fontSize: 12, color: pa.muted, marginTop: 1 },
  stat: { flex: 1, backgroundColor: pa.surface, borderRadius: paRadius.sm, borderWidth: 1, borderColor: pa.lineSoft, padding: 12 },
  statLabel: { fontFamily: paFonts.semibold, fontSize: 11, color: pa.muted, textTransform: 'uppercase', letterSpacing: 0.6 },
  statValue: { fontFamily: paFonts.black, fontSize: 20, marginTop: 4, fontVariant: ['tabular-nums'] },
  bar: { height: 8, borderRadius: 4, backgroundColor: pa.lineSoft, overflow: 'hidden' },
  barFill: { height: 8, borderRadius: 4 },
});
