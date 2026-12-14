/**
 * Prompt Aid design tokens — matched to the website's premium skin
 * (backend/public/assets/css/pa-site.css): navy ink, cool paper, signal red
 * as the one loud colour, soft rounded cards, pill buttons and Plus Jakarta
 * Sans (loaded via @expo-google-fonts/plus-jakarta-sans in App.tsx).
 *
 * New screens should use `pa` directly. `colors`, `spacing`, `font` and
 * `radius` are compatibility aliases so every existing screen picks up the
 * new look without a rewrite.
 */
export const pa = {
  ink: '#0B1B3F',
  inkSoft: '#344054',
  paper: '#F5F7FB',
  surface: '#FFFFFF',
  surface2: '#FAFBFD',
  line: '#E3E8F0',
  lineSoft: '#EEF1F6',
  muted: '#667085',
  muted2: '#98A2B3',
  signal: '#D0211C',
  signalInk: '#A8170F',
  signalWash: '#FDEEED',
  beacon: '#F5B300',
  beaconWash: '#FFF6DB',
  beaconLine: '#F3DC8F',
  go: '#12805C',
  goWash: '#E5F6EF',
  info: '#2563EB',
  infoWash: '#EAF1FE',
  navy: '#0A1F4D',
  navy2: '#12307A',
  sky: '#0EA5E9',
  amber: '#F59E0B',
  sats: { red: '#C8102E', orange: '#E4701E', yellow: '#F5B300', green: '#12805C' },
} as const;

/** Gradients used by buttons, hero cards and the brand strip. */
export const paGradients = {
  signal: ['#E0362F', '#C81E18'] as const,
  navy: ['#0A1F4D', '#12307A'] as const,
  brand: ['#2563EB', '#0EA5E9', '#FBBF24', '#F97316', '#D0211C'] as const,
};

export const paFonts = {
  regular: 'PlusJakartaSans_400Regular',
  medium: 'PlusJakartaSans_500Medium',
  semibold: 'PlusJakartaSans_600SemiBold',
  bold: 'PlusJakartaSans_700Bold',
  black: 'PlusJakartaSans_800ExtraBold',
  light: 'PlusJakartaSans_400Regular',
};
export const paRadius = { none: 0, sm: 12, md: 18, lg: 26, pill: 999 };
export const space = [0, 4, 8, 12, 16, 20, 24, 32, 40, 56, 80] as const;
export const type = {
  h1: { fontFamily: paFonts.black, fontSize: 28, letterSpacing: -0.6, lineHeight: 33, color: pa.ink },
  h2: { fontFamily: paFonts.black, fontSize: 25, letterSpacing: -0.5, lineHeight: 30, color: pa.ink },
  h3: { fontFamily: paFonts.bold, fontSize: 17, letterSpacing: -0.2, color: pa.ink },
  body: { fontFamily: paFonts.regular, fontSize: 15, lineHeight: 22 },
  small: { fontFamily: paFonts.regular, fontSize: 12, color: pa.muted },
  label: { fontFamily: paFonts.black, fontSize: 11, letterSpacing: 1.4, textTransform: 'uppercase' as const, color: pa.muted },
  num: { fontFamily: paFonts.black, fontVariant: ['tabular-nums' as const], letterSpacing: -0.4 },
};
export const hitSlop = 44;
/** Soft, navy-tinted shadow like the website cards. */
export const paShadow = { shadowColor: '#0B1B3F', shadowOpacity: 0.08, shadowRadius: 14, shadowOffset: { width: 0, height: 6 }, elevation: 3 };
export const paShadowLift = { shadowColor: '#0B1B3F', shadowOpacity: 0.16, shadowRadius: 20, shadowOffset: { width: 0, height: 10 }, elevation: 8 };

// ---------------------------------------------------------------------
// Compatibility layer — old token names, new values.
// ---------------------------------------------------------------------
export const colors = {
  primary: pa.signal,
  primaryDark: pa.signalInk,
  primaryLight: pa.signalWash,
  secondary: pa.ink,
  accent: pa.info,
  accentLight: pa.infoWash,
  success: pa.go,
  successLight: pa.goWash,
  warning: '#8A6100',
  warningLight: pa.beaconWash,
  danger: pa.signalInk,
  dangerLight: pa.signalWash,
  beacon: pa.beacon,
  beaconWash: pa.beaconWash,
  gray50: pa.paper,
  gray100: pa.lineSoft,
  gray200: pa.line,
  gray300: '#D0D5DD',
  gray400: '#B4BCC8',
  gray500: pa.muted2,
  gray600: pa.muted,
  gray700: pa.inkSoft,
  gray800: '#1D2939',
  gray900: pa.ink,
  white: pa.surface,
};

export const spacing = { xs: 4, sm: 8, md: 16, lg: 24, xl: 32, xxl: 48 };

export const radius = { sm: 8, md: 12, lg: 18, xl: 26, full: 999 };

export const font = {
  regular: paFonts.regular,
  medium: paFonts.medium,
  semibold: paFonts.semibold,
  bold: paFonts.bold,
};

export const shadow = {
  card: paShadow,
};

export function statusColor(status: string): { fg: string; bg: string } {
  const success = ['completed', 'confirmed', 'paid', 'active', 'approved', 'success', 'available', 'won', 'acknowledged', 'submitted'];
  const warning = ['pending', 'checked_in', 'unpaid', 'partially_paid', 'pending_approval', 'requested', 'accepted', 'driver_enroute', 'arrived', 'in_progress', 'busy', 'planned', 'draft', 'open'];
  const danger = ['cancelled', 'no_show', 'failed', 'suspended', 'rejected', 'refunded', 'urgent', 'lost', 'overdue'];

  if (success.includes(status)) return { fg: colors.success, bg: colors.successLight };
  if (warning.includes(status)) return { fg: colors.warning, bg: colors.warningLight };
  if (danger.includes(status)) return { fg: colors.danger, bg: colors.dangerLight };
  return { fg: colors.gray600, bg: colors.gray100 };
}
