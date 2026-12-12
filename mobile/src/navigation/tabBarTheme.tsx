import React from 'react';
import { StyleSheet, View } from 'react-native';
import { Ionicons } from '@expo/vector-icons';
import type { BottomTabNavigationOptions } from '@react-navigation/bottom-tabs';
import { pa, paFonts } from '../theme';

/**
 * Shared bottom-tab styling for every role's tab navigator, matching the
 * website skin: white bar with a soft shadow, signal-red active tab with a
 * small pill behind the icon, cool grey inactive icons.
 */
export const TAB_ACTIVE = pa.signal;
export const TAB_INACTIVE = pa.muted2;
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
    elevation: 8,
    shadowColor: pa.ink,
    shadowOpacity: 0.06,
    shadowRadius: 12,
    shadowOffset: { width: 0, height: -4 },
  },
  tabBarLabelStyle: { fontFamily: paFonts.semibold, fontSize: 11 },
};

/** `tabBarIcon` renderer for an Ionicons outline glyph, tinted by focus state. */
export function tabIcon(name: TabIconName) {
  return ({ color, focused }: { focused: boolean; color: string; size: number }) => (
    <View style={{ paddingHorizontal: 14, paddingVertical: 2, borderRadius: 999, backgroundColor: focused ? pa.signalWash : 'transparent' }}>
      <Ionicons name={name} size={TAB_ICON_SIZE - 1} color={color} />
    </View>
  );
}
