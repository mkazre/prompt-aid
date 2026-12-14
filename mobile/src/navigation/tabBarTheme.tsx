import React from 'react';
import { StyleSheet } from 'react-native';
import { Ionicons } from '@expo/vector-icons';
import type { BottomTabNavigationOptions } from '@react-navigation/bottom-tabs';
import { pa, paFonts } from '../theme';

/**
 * Shared bottom-tab styling for every role's tab navigator, matching the
 * app design: white bar, thin outline icons, signal-red active icon + label.
 */
export const TAB_ACTIVE = pa.signal;
export const TAB_INACTIVE = '#8A94A6';
const TAB_ICON_SIZE = 23;

export type TabIconName = React.ComponentProps<typeof Ionicons>['name'];

export const tabBarScreenOptions: BottomTabNavigationOptions = {
  headerShown: false,
  tabBarActiveTintColor: TAB_ACTIVE,
  tabBarInactiveTintColor: TAB_INACTIVE,
  tabBarStyle: {
    backgroundColor: '#FFFFFF',
    borderTopColor: pa.line,
    borderTopWidth: StyleSheet.hairlineWidth,
    elevation: 10,
    shadowColor: pa.ink,
    shadowOpacity: 0.06,
    shadowRadius: 14,
    shadowOffset: { width: 0, height: -4 },
  },
  tabBarItemStyle: { paddingTop: 4 },
  tabBarLabelStyle: { fontFamily: paFonts.semibold, fontSize: 11 },
};

/** Header style for every stack: paper background, no divider, bold navy title. */
export const stackHeaderOptions = {
  headerTintColor: pa.ink,
  headerTitleStyle: { fontFamily: paFonts.black, fontSize: 17, color: pa.ink },
  headerStyle: { backgroundColor: pa.paper },
  headerShadowVisible: false,
  contentStyle: { backgroundColor: pa.paper },
} as const;

/**
 * `tabBarIcon` renderer: outline glyph when idle, filled glyph when focused
 * (pass the outline name, e.g. 'home-outline').
 */
export function tabIcon(name: TabIconName) {
  return ({ color, focused }: { focused: boolean; color: string; size: number }) => {
    const filled = focused ? (String(name).replace(/-outline$/, '') as TabIconName) : name;
    return <Ionicons name={filled in Ionicons.glyphMap ? filled : name} size={TAB_ICON_SIZE} color={color} />;
  };
}
