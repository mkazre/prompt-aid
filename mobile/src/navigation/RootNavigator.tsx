import React from 'react';
import { ActivityIndicator, View } from 'react-native';
import { NavigationContainer, createNavigationContainerRef } from '@react-navigation/native';
import { Linking } from 'react-native';
import { useAlerts } from '../services/alerts';
import ProviderDispatchHost from '../components/ProviderDispatchHost';
import PatientCallHost from '../components/PatientCallHost';
import PracticeCallHost from '../components/PracticeCallHost';
import PracticeCallScreen from '../screens/comms/PracticeCallScreen';
import PracticeTabs from './PracticeTabs';
import ConsultCardScreen from '../screens/comms/ConsultCardScreen';
import ConsultHubScreen from '../screens/comms/ConsultHubScreen';
import { createNativeStackNavigator } from '@react-navigation/native-stack';
import { useAuth } from '../context/AuthContext';
import OnboardingScreen from '../screens/OnboardingScreen';
import LoginScreen from '../screens/LoginScreen';
import RegisterScreen from '../screens/RegisterScreen';
import AccountSignupScreen from '../screens/AccountSignupScreen';
import ProviderSignupScreen from '../screens/ProviderSignupScreen';
import PatientTabs from './PatientTabs';
import DriverTabs from './DriverTabs';
import ThirdPartyTabs from './ThirdPartyTabs';
import DoctorTabs from './DoctorTabs';
import PharmacyTabs from './PharmacyTabs';
import SalesTabs from './SalesTabs';
import NotificationsScreen from '../screens/comms/NotificationsScreen';
import ChatListScreen from '../screens/comms/ChatListScreen';
import ChatScreen from '../screens/comms/ChatScreen';
import VideoCallScreen from '../screens/comms/VideoCallScreen';
import SecurityScreen from '../screens/SecurityScreen';
import SupportScreen from '../screens/support/SupportScreen';
import SupportNewScreen from '../screens/support/SupportNewScreen';
import SupportThreadScreen from '../screens/support/SupportThreadScreen';
import HelpCentreScreen from '../screens/support/HelpCentreScreen';
import FeedbackScreen from '../screens/support/FeedbackScreen';
import PrivacyScreen from '../screens/PrivacyScreen';
import MoneyScreen from '../screens/finance/MoneyScreen';
import SubscriptionsScreen from '../screens/patient/SubscriptionsScreen';
import { colors, pa, paFonts } from '../theme';

const Stack = createNativeStackNavigator();
const navRef = createNavigationContainerRef<any>();
const AppStack = createNativeStackNavigator();

function AuthStack() {
  return (
    <Stack.Navigator screenOptions={{ headerShown: false }}>
      <Stack.Screen name="Onboarding" component={OnboardingScreen} />
      <Stack.Screen name="Login" component={LoginScreen} />
      <Stack.Screen name="Register" component={RegisterScreen} />
      <Stack.Screen name="AccountSignup" component={AccountSignupScreen} />
      <Stack.Screen name="ProviderSignup" component={ProviderSignupScreen} />
    </Stack.Navigator>
  );
}

/**
 * Signed-in shell: the role's tab navigator ("Main") plus screens every
 * role can reach from anywhere — notifications, chat and the in-app video
 * call. `navigation.navigate('Chat' | 'ChatList' | 'Notifications' |
 * 'VideoCall', ...)` from any nested tab screen bubbles up to here.
 */
const supportHeader = {
  headerShown: true,
  headerTintColor: pa.ink,
  headerStyle: { backgroundColor: pa.surface },
  headerTitleStyle: { fontFamily: paFonts.bold },
  headerShadowVisible: false,
};

function SignedInStack({ Tabs }: { Tabs: React.ComponentType<any> }) {
  return (
    <AppStack.Navigator screenOptions={{ headerShown: false }}>
      <AppStack.Screen name="Main" component={Tabs} />
      <AppStack.Screen name="Notifications" component={NotificationsScreen} />
      <AppStack.Screen name="ChatList" component={ChatListScreen} />
      <AppStack.Screen name="Chat" component={ChatScreen} />
      <AppStack.Screen
        name="Security"
        component={SecurityScreen}
        options={{ headerShown: true, title: 'Login & security', headerTintColor: pa.ink, headerTitleStyle: { fontFamily: paFonts.bold }, headerShadowVisible: false }}
      />
            <AppStack.Screen name="VideoCall" component={VideoCallScreen} options={{ presentation: 'fullScreenModal', animation: 'fade', gestureEnabled: false }} />
      {/* Consult hub (both sides): video / in-app voice / chat, phone + WhatsApp fallback. */}
      <AppStack.Screen
        name="ConsultHub"
        component={ConsultHubScreen}
        options={{ headerShown: true, title: 'Consult', headerTintColor: pa.ink, headerTitleStyle: { fontFamily: paFonts.bold }, headerShadowVisible: false }}
      />
      {/* Orange practice call (patient + practice): in-app voice call, booking and shuttle on the call. */}
      <AppStack.Screen
        name="PracticeCall"
        component={PracticeCallScreen}
        options={{ headerShown: true, title: 'Call', headerTintColor: pa.ink, headerTitleStyle: { fontFamily: paFonts.bold }, headerShadowVisible: false }}
      />
      {/* Doctor's call-back consult card (orange triage call back / booked call back). */}
      <AppStack.Screen
        name="ConsultCard"
        component={ConsultCardScreen}
        options={{ headerShown: true, title: 'Call-back consult', headerTintColor: pa.ink, headerTitleStyle: { fontFamily: paFonts.bold }, headerShadowVisible: false }}
      />
      {/* Help & support (every role), Help centre FAQs and the NPS survey. */}
      <AppStack.Group screenOptions={supportHeader}>
        <AppStack.Screen name="Support" component={SupportScreen} options={{ title: 'Help & support' }} />
        <AppStack.Screen name="SupportNew" component={SupportNewScreen} options={{ title: 'New ticket' }} />
        <AppStack.Screen name="SupportThread" component={SupportThreadScreen} options={{ title: 'Ticket' }} />
        <AppStack.Screen name="HelpCentre" component={HelpCentreScreen} options={{ title: 'Help centre' }} />
        <AppStack.Screen name="Feedback" component={FeedbackScreen} options={{ title: 'Your feedback', presentation: 'modal' }} />
        <AppStack.Screen name="Privacy" component={PrivacyScreen} options={{ title: 'Privacy & my data' }} />
        <AppStack.Screen name="Money" component={MoneyScreen} options={{ title: 'Earnings & payouts' }} />
        <AppStack.Screen name="Subscriptions" component={SubscriptionsScreen} options={{ title: 'Plans & subscriptions' }} />
      </AppStack.Group>
    </AppStack.Navigator>
  );
}

export default function RootNavigator() {
  const { user, loading } = useAuth();

  // Alerts with sound for every role; tapping one opens the right place.
  useAlerts(!!user, (data) => {
    if (!navRef.isReady()) return;
    // Incoming request offers open the full-screen alert (ProviderDispatchHost), not the feed.
    if (data?.type === 'dispatch_offer' || data?.offer_key) return;
    // Orange practice call ringing / updated: open the call (accept / decline is on that screen too).
    const practiceCallId = Number(data?.call_id ?? data?.params?.call_id);
    if ((data?.type === 'practice_call' || data?.route === 'practice_call') && practiceCallId) {
      (navRef.navigate as (n: string, p?: object) => void).call(navRef, 'PracticeCall', { callId: practiceCallId });
      return;
    }
    // "Dr X is calling you — tap to join": straight into the in-app video call.
    const callId = Number(data?.appointment_id ?? data?.params?.appointment_id);
    if (data?.type === 'consult_call' && callId) {
      const voice = (data?.channel ?? data?.params?.channel) === 'voice';
      (navRef.navigate as (n: string, p?: object) => void).call(navRef, 'VideoCall', { appointmentId: callId, name: data?.doctor_name, audioOnly: voice });
      return;
    }
    // Consult hub updates (patient asked for a call back, consult ended, …).
    if ((data?.route === 'consult_hub' || data?.type === 'consult_hub') && callId) {
      // Doctor: "patient chose a video / voice call — join now" opens straight into that call.
      const ch = data?.channel ?? data?.params?.channel;
      const autoStart = user?.role === 'doctor' && (ch === 'video' || ch === 'voice') ? ch : undefined;
      (navRef.navigate as (n: string, p?: object) => void).call(navRef, 'ConsultHub', { appointmentId: callId, autoStart });
      return;
    }
    // On-demand request updates (matched, call back accepted, no doctor) open the request screen.
    if (data?.route === 'see_doctor_now' || data?.type === 'consult_callback') {
      (navRef.navigate as (n: string, p?: object) => void).call(navRef, 'Main', { screen: 'Home', params: { screen: 'InstantConsult' } });
      return;
    }
    if (data?.route === 'ChatList' || data?.type === 'chat_message') navRef.navigate('ChatList');
    else if (data?.route === 'support_ticket' && data?.params?.ticket_id) navRef.navigate('SupportThread', { ticketId: data.params.ticket_id });
    else if (data?.route === 'feedback' && data?.params?.token) navRef.navigate('Feedback', { token: data.params.token });
    else if (typeof data?.url === 'string' && /^https?:\/\//.test(data.url)) Linking.openURL(data.url);
    else navRef.navigate('Notifications');
  });

  if (loading) {
    return (
      <View style={{ flex: 1, alignItems: 'center', justifyContent: 'center', backgroundColor: pa.paper }}>
        <ActivityIndicator color={pa.signal} size="large" />
      </View>
    );
  }

  // Prompt Aid's own staff (sales reps, field officers, managers) get the team app; everyone else their role's tabs.
  const staff = user?.role === 'super_admin' || user?.role === 'employee' || user?.workspace === 'sales';
  const Tabs = staff
    ? SalesTabs
    : user?.role === 'driver'
      ? DriverTabs
      : user?.role === 'third_party'
        ? ThirdPartyTabs
        : user?.role === 'doctor'
          ? DoctorTabs
          : user?.role === 'pharmacy_admin'
            ? PharmacyTabs
            : user?.role === 'practice_reception' || user?.role === 'clinic_admin'
              ? PracticeTabs
              : PatientTabs;

  return (
    <NavigationContainer ref={navRef}>
      {!user ? <AuthStack /> : <SignedInStack key={`${user.role}:${user.workspace ?? ''}`} Tabs={Tabs} />}
      {/* Incoming request alert (swipe/accept/decline) over every screen for provider roles. */}
      {user ? <ProviderDispatchHost role={user.role} navigate={(name, params) => navRef.isReady() && (navRef.navigate as (n: string, p?: object) => void).call(navRef, name, params)} /> : null}
      {/* Patients: "Dr X is calling you" — incoming video consult over every screen, auto-joins in-app. */}
      {user ? (
        <PatientCallHost
          enabled={user.role === 'patient'}
          navigate={(name, params) => navRef.isReady() && (navRef.navigate as (n: string, p?: object) => void).call(navRef, name, params)}
        />
      ) : null}
      {/* Orange practice call ringing (patients + practice users): accept / decline over every screen. */}
      {user ? (
        <PracticeCallHost
          enabled={['patient', 'practice_reception', 'doctor', 'clinic_admin'].includes(user.role)}
          navigate={(name, params) => navRef.isReady() && (navRef.navigate as (n: string, p?: object) => void).call(navRef, name, params)}
        />
      ) : null}
    </NavigationContainer>
  );
}
