import React, { useEffect, useState } from 'react';
import { AppState } from 'react-native';
import { createBottomTabNavigator } from '@react-navigation/bottom-tabs';
import { createNativeStackNavigator } from '@react-navigation/native-stack';
import { api } from '../api/client';
import { useAuth } from '../context/AuthContext';
import TodayScreen from '../screens/sales/TodayScreen';
import PlanVisitScreen from '../screens/sales/PlanVisitScreen';
import VisitHistoryScreen from '../screens/sales/VisitHistoryScreen';
import LeadsScreen from '../screens/sales/LeadsScreen';
import LeadDetailScreen from '../screens/sales/LeadDetailScreen';
import LeadFormScreen from '../screens/sales/LeadFormScreen';
import DealDetailScreen from '../screens/sales/DealDetailScreen';
import TeamScreen from '../screens/sales/TeamScreen';
import TeamChatScreen from '../screens/sales/TeamChatScreen';
import MeScreen from '../screens/sales/MeScreen';
import PerformanceScreen from '../screens/sales/PerformanceScreen';
import SelfServiceScreen from '../screens/sales/SelfServiceScreen';
import ClaimFormScreen from '../screens/sales/ClaimFormScreen';
import type { Badges } from '../screens/sales/TeamScreen';
import { pa, paFonts } from '../theme';
import { tabBarScreenOptions, tabIcon } from './tabBarTheme';

const Tab = createBottomTabNavigator();
const TodayStack = createNativeStackNavigator();
const LeadsStack = createNativeStackNavigator();
const TeamStack = createNativeStackNavigator();
const MeStack = createNativeStackNavigator();

const header = {
  headerTintColor: pa.ink,
  headerTitleStyle: { fontFamily: paFonts.bold },
  headerStyle: { backgroundColor: pa.surface },
  headerShadowVisible: false,
  headerBackTitle: 'Back',
};

function TodayNav() {
  return (
    <TodayStack.Navigator screenOptions={header}>
      <TodayStack.Screen name="TodayHome" component={TodayScreen} options={{ headerShown: false }} />
      <TodayStack.Screen name="PlanVisit" component={PlanVisitScreen} options={{ title: 'Plan a visit' }} />
      <TodayStack.Screen name="VisitHistory" component={VisitHistoryScreen} options={{ title: 'Visit history' }} />
    </TodayStack.Navigator>
  );
}

function LeadsNav() {
  return (
    <LeadsStack.Navigator screenOptions={header}>
      <LeadsStack.Screen name="LeadsHome" component={LeadsScreen} options={{ headerShown: false }} />
      <LeadsStack.Screen name="LeadDetail" component={LeadDetailScreen} options={{ title: 'Lead' }} />
      <LeadsStack.Screen name="LeadForm" component={LeadFormScreen} options={({ route }: any) => ({ title: route.params?.lead ? 'Edit lead' : 'Add lead' })} />
      <LeadsStack.Screen name="DealDetail" component={DealDetailScreen} options={{ title: 'Deal' }} />
      <LeadsStack.Screen name="PlanVisit" component={PlanVisitScreen} options={{ title: 'Plan a visit' }} />
    </LeadsStack.Navigator>
  );
}

function TeamNav() {
  return (
    <TeamStack.Navigator screenOptions={header}>
      <TeamStack.Screen name="TeamHome" component={TeamScreen} options={{ headerShown: false }} />
      <TeamStack.Screen name="TeamChat" component={TeamChatScreen} options={{ title: 'Chat' }} />
    </TeamStack.Navigator>
  );
}

function MeNav() {
  return (
    <MeStack.Navigator screenOptions={header}>
      <MeStack.Screen name="MeHome" component={MeScreen} options={{ headerShown: false }} />
      <MeStack.Screen name="Performance" component={PerformanceScreen} options={{ title: 'My performance' }} />
      <MeStack.Screen name="SelfService" component={SelfServiceScreen} options={{ title: 'Self-service' }} />
      <MeStack.Screen name="ClaimForm" component={ClaimFormScreen} options={{ title: 'New expense claim' }} />
    </MeStack.Navigator>
  );
}

/** Small poll for the Team badge (chat unread + announcements to confirm + report due). */
function useBadges(enabled: boolean) {
  const [b, setB] = useState<Badges | null>(null);
  useEffect(() => {
    if (!enabled) return;
    let live = true;
    const load = () => api.get<Badges>('/staff/badges').then(({ data }) => live && setB(data)).catch(() => {});
    load();
    const t = setInterval(load, 60000);
    const sub = AppState.addEventListener('change', (st) => st === 'active' && load());
    return () => {
      live = false;
      clearInterval(t);
      sub.remove();
    };
  }, [enabled]);
  return b;
}

/**
 * Prompt Aid's own team: the sales & field app (Today, Leads, Team, Me).
 * Tabs follow what the server says this login may use; staff without sales
 * access still get Team (announcements) and Me (payslips, leave, claims).
 */
export default function SalesTabs() {
  const { user } = useAuth();
  const sales = user?.workspace === 'sales';
  const f = user?.features ?? {};
  const team = !!(f.chat || f.announcements || f.daily_report);
  const badges = useBadges(team);
  const teamBadge = badges ? badges.chat + badges.pending_ack + badges.report_due + (f.chat ? 0 : badges.announcements) : 0;

  return (
    <Tab.Navigator screenOptions={tabBarScreenOptions}>
      {sales ? <Tab.Screen name="Today" component={TodayNav} options={{ tabBarIcon: tabIcon('sunny-outline') }} /> : null}
      {sales && (f.leads || f.pipeline) ? <Tab.Screen name="Leads" component={LeadsNav} options={{ tabBarIcon: tabIcon('people-outline'), title: f.leads ? 'Leads' : 'Pipeline' }} /> : null}
      {team ? (
        <Tab.Screen
          name="Team"
          component={TeamNav}
          options={{ tabBarIcon: tabIcon('chatbubbles-outline'), tabBarBadge: teamBadge > 0 ? (teamBadge > 99 ? '99+' : teamBadge) : undefined, tabBarBadgeStyle: { backgroundColor: pa.signal, fontFamily: paFonts.bold, fontSize: 10 } }}
        />
      ) : null}
      <Tab.Screen name="Me" component={MeNav} options={{ tabBarIcon: tabIcon('person-circle-outline') }} />
    </Tab.Navigator>
  );
}
