import React, { useEffect, useState } from 'react';
import { Image, ImageSourcePropType, Pressable, RefreshControl, ScrollView, StyleSheet, Text, View } from 'react-native';
import { StatusBar } from 'expo-status-bar';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { Ionicons } from '@expo/vector-icons';
import { PaAvatar } from '../../components/pa';
import { paFonts } from '../../theme';
import { useAuth } from '../../context/AuthContext';
import CommsHeaderIcons from '../../components/CommsHeaderIcons';
import AnnouncementBanner from '../../components/AnnouncementBanner';
import { TriagePromptModal } from '../../components/pa/triage-extras';
import { navigateForEmergencyAction, openEmergencyLevel } from '../../components/pa/care-extras';
import { FeatureKey, featureOn, useSiteContent } from '../../services/siteContent';

// The PromptAid Emergency Scale opens once per app session, like the website popup.
let emergencyScaleShown = false;

type Service = {
  key: string;
  title: string;
  text: string;
  image: ImageSourcePropType;
  feature?: FeatureKey;
  go: (tabs: any) => void;
};

/** The six home cards (artwork: assets/home). Each opens the matching inner page. */
const SERVICES: Service[] = [
  {
    key: 'doctors',
    title: 'Doctors & Specialists',
    text: 'Find healthcare professionals and book consultations.',
    image: require('../../../assets/home/doctors.jpg'),
    go: (tabs) => tabs.navigate('Care', { screen: 'FindCare', params: { group: 'all' } }),
  },
  {
    key: 'pharmacy',
    title: 'Pharmacy Services',
    text: 'Order medicine and send your scripts to a pharmacy.',
    image: require('../../../assets/home/pharmacy.jpg'),
    feature: 'shop',
    go: (tabs) => tabs.navigate('Pharmacy', { screen: 'Shop' }),
  },
  {
    key: 'laboratory',
    title: 'Laboratory Services',
    text: 'Find diagnostic testing facilities.',
    image: require('../../../assets/home/laboratory.jpg'),
    feature: 'labs',
    go: (tabs) => tabs.navigate('Care', { screen: 'FindCare', params: { group: 'laboratories' } }),
  },
  {
    key: 'radiology',
    title: 'Radiology Services',
    text: 'Find imaging and diagnostic centres.',
    image: require('../../../assets/home/radiology.jpg'),
    feature: 'labs',
    go: (tabs) => tabs.navigate('Care', { screen: 'FindCare', params: { group: 'radiology' } }),
  },
  {
    key: 'clinics',
    title: 'Clinics & Healthcare Facilities',
    text: 'Discover healthcare facilities near you.',
    image: require('../../../assets/home/clinics.jpg'),
    go: (tabs) => tabs.navigate('Care', { screen: 'Clinics' }),
  },
  {
    key: 'transport',
    title: 'Patient Transportation',
    text: 'Arrange a shuttle to and from your care.',
    image: require('../../../assets/home/transport.jpg'),
    feature: 'shuttle',
    go: (tabs) => tabs.navigate('Rides', { screen: 'ShuttleRequest' }),
  },
];

/**
 * Patient home — deliberately simple: the Emergency Scale (opens once per
 * session, and from the red button) and the six service cards. Everything
 * that used to live here moved to its own page:
 *  - next appointment / results / scripts / home widgets → Record tab;
 *  - top-rated providers + practitioner status note → Find care;
 *  - "Why Prompt Aid" + topic of the month → Record tab ("Discover").
 */
export default function HomeScreen({ navigation }: any) {
  const insets = useSafeAreaInsets();
  const { user } = useAuth();
  const content = useSiteContent();
  const [scaleOpen, setScaleOpen] = useState(false);
  const [refreshKey, setRefreshKey] = useState(0);
  const tabs = navigation.getParent?.() ?? navigation;

  useEffect(() => {
    if (!emergencyScaleShown) {
      emergencyScaleShown = true;
      setScaleOpen(true);
    }
  }, []);

  // Switched-off services (Staff → System → Features) lose their card.
  const cards = SERVICES.filter((s) => !s.feature || featureOn(content, s.feature));
  const first = user?.name?.split(' ')[0];

  return (
    <View style={styles.page}>
      <StatusBar style="light" />
      <ScrollView
        contentContainerStyle={{ paddingHorizontal: 16, paddingTop: insets.top + 12, paddingBottom: 36 }}
        refreshControl={<RefreshControl tintColor="#fff" refreshing={false} onRefresh={() => setRefreshKey((k) => k + 1)} />}
      >
        <View style={styles.header}>
          <View style={{ flex: 1, marginRight: 10 }}>
            <Text style={styles.hello}>Good {timeOfDay()}</Text>
            {first ? <Text style={styles.name} numberOfLines={1}>{first}</Text> : null}
          </View>
          <CommsHeaderIcons showMessages dark />
          <Pressable onPress={() => tabs.navigate('Profile', { screen: 'ProfileHome', initial: false })} accessibilityLabel="Profile" hitSlop={8} style={{ marginLeft: 10 }}>
            <PaAvatar name={user?.name} size={42} />
          </Pressable>
        </View>

        {/* Admin notices (only when one is live). */}
        <AnnouncementBanner refreshKey={refreshKey} />

        <TriagePromptModal
          visible={scaleOpen}
          onDismiss={() => setScaleOpen(false)}
          onAction={(action) => navigateForEmergencyAction(navigation, action)}
          onLevel={(level) => openEmergencyLevel(navigation, level)}
        />

        {/* Re-opens the Emergency Scale after it was closed. */}
        <Pressable style={({ pressed }) => [styles.emergency, pressed && { opacity: 0.9 }]} onPress={() => setScaleOpen(true)} accessibilityRole="button">
          <View style={styles.emIcon}>
            <Ionicons name="medkit" size={20} color="#fff" />
          </View>
          <View style={{ flex: 1 }}>
            <Text style={styles.emTitle}>Need care now?</Text>
            <Text style={styles.emSub} numberOfLines={2}>{content.emergency.eyebrow} — get help, a doctor now, or book care</Text>
          </View>
          <Ionicons name="chevron-forward" size={20} color="#fff" />
        </Pressable>

        <Text style={styles.heading}>Our major healthcare services</Text>
        <View style={styles.grid}>
          {cards.map((s) => (
            <Pressable key={s.key} onPress={() => s.go(tabs)} style={({ pressed }) => [styles.card, pressed && { opacity: 0.85, transform: [{ scale: 0.98 }] }]} accessibilityRole="button" accessibilityLabel={s.title}>
              <Image source={s.image} style={styles.image} resizeMode="cover" />
              <Text style={styles.cardTitle}>{s.title}</Text>
              <Text style={styles.cardText}>{s.text}</Text>
            </Pressable>
          ))}
        </View>
      </ScrollView>
    </View>
  );
}

function timeOfDay() {
  const h = new Date().getHours();
  if (h < 12) return 'morning';
  if (h < 18) return 'afternoon';
  return 'evening';
}

const styles = StyleSheet.create({
  page: { flex: 1, backgroundColor: '#0B0B0D' },
  header: { flexDirection: 'row', alignItems: 'center', marginBottom: 16 },
  hello: { fontFamily: paFonts.regular, fontSize: 13, color: 'rgba(255,255,255,0.7)' },
  name: { fontFamily: paFonts.black, fontSize: 24, color: '#fff', marginTop: 1 },
  emergency: { flexDirection: 'row', alignItems: 'center', gap: 12, backgroundColor: '#D0211C', borderRadius: 16, padding: 14, marginBottom: 24 },
  emIcon: { width: 38, height: 38, borderRadius: 19, backgroundColor: 'rgba(255,255,255,0.18)', alignItems: 'center', justifyContent: 'center' },
  emTitle: { fontFamily: paFonts.black, fontSize: 16, color: '#fff' },
  emSub: { fontFamily: paFonts.regular, fontSize: 12, color: 'rgba(255,255,255,0.88)', marginTop: 2 },
  heading: { fontFamily: paFonts.black, fontSize: 22, color: '#fff', marginBottom: 14 },
  grid: { flexDirection: 'row', flexWrap: 'wrap', justifyContent: 'space-between', rowGap: 22 },
  card: { width: '48%' },
  image: { width: '100%', aspectRatio: 4 / 3, borderRadius: 18, backgroundColor: '#F2EEE6' },
  cardTitle: { fontFamily: paFonts.black, fontSize: 16, lineHeight: 20, color: '#fff', marginTop: 10 },
  cardText: { fontFamily: paFonts.regular, fontSize: 13, lineHeight: 18, color: 'rgba(255,255,255,0.68)', marginTop: 4 },
});
