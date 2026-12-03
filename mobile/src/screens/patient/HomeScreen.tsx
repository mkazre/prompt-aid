import React, { useEffect, useState } from 'react';
import { Image, ImageSourcePropType, Pressable, RefreshControl, ScrollView, StyleSheet, Text, useWindowDimensions, View } from 'react-native';
import { StatusBar } from 'expo-status-bar';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { Ionicons } from '@expo/vector-icons';
import { PaAvatar } from '../../components/pa';
import { pa, paFonts } from '../../theme';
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
    key: 'transport',
    title: 'Patient Transportation',
    text: 'Arrange a shuttle to and from your care.',
    image: require('../../../assets/home/transport.jpg'),
    feature: 'shuttle',
    go: (tabs) => tabs.navigate('Rides', { screen: 'ShuttleRequest' }),
  },
  {
    key: 'clinics',
    title: 'Clinics & Healthcare Facilities',
    text: 'Discover healthcare facilities near you.',
    image: require('../../../assets/home/clinics.jpg'),
    go: (tabs) => tabs.navigate('Care', { screen: 'Clinics' }),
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
  const { width } = useWindowDimensions();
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
  // Fixed pixel sizes (two per row) so cards never stretch; image keeps the artwork's 4:3 shape.
  const cardW = Math.floor((width - PAD * 2 - GAP) / 2);
  const imgH = Math.round(cardW * 0.75);
  const rows: Service[][] = [];
  for (let i = 0; i < cards.length; i += 2) rows.push(cards.slice(i, i + 2));
  const first = user?.name?.split(' ')[0];

  return (
    <View style={styles.page}>
      <StatusBar style="dark" />
      <ScrollView
        contentContainerStyle={{ paddingHorizontal: PAD, paddingTop: insets.top + 12, paddingBottom: 36 }}
        refreshControl={<RefreshControl refreshing={false} onRefresh={() => setRefreshKey((k) => k + 1)} />}
      >
        <View style={styles.header}>
          <View style={{ flex: 1, marginRight: 10 }}>
            <Text style={styles.hello}>Good {timeOfDay()}</Text>
            {first ? <Text style={styles.name} numberOfLines={1}>{first}</Text> : null}
          </View>
          <CommsHeaderIcons showMessages />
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
        {rows.map((row, ri) => (
          <View key={ri} style={styles.row}>
            {row.map((s) => (
              <Pressable
                key={s.key}
                onPress={() => s.go(tabs)}
                style={({ pressed }) => [styles.card, { width: cardW }, pressed && { opacity: 0.85 }]}
                accessibilityRole="button"
                accessibilityLabel={s.title}
              >
                <Image source={s.image} style={{ width: cardW, height: imgH }} resizeMode="cover" />
                <View style={styles.cardBody}>
                  <Text style={styles.cardTitle} numberOfLines={2}>{s.title}</Text>
                  <Text style={styles.cardText} numberOfLines={3}>{s.text}</Text>
                </View>
              </Pressable>
            ))}
            {row.length === 1 ? <View style={{ width: cardW }} /> : null}
          </View>
        ))}
      </ScrollView>
    </View>
  );
}

const PAD = 16;
const GAP = 12;

function timeOfDay() {
  const h = new Date().getHours();
  if (h < 12) return 'morning';
  if (h < 18) return 'afternoon';
  return 'evening';
}

const styles = StyleSheet.create({
  page: { flex: 1, backgroundColor: pa.paper },
  header: { flexDirection: 'row', alignItems: 'center', marginBottom: 16 },
  hello: { fontFamily: paFonts.regular, fontSize: 13, color: pa.muted },
  name: { fontFamily: paFonts.black, fontSize: 24, color: pa.ink, marginTop: 1 },
  emergency: { flexDirection: 'row', alignItems: 'center', gap: 12, backgroundColor: '#D0211C', borderRadius: 16, padding: 14, marginBottom: 22 },
  emIcon: { width: 38, height: 38, borderRadius: 19, backgroundColor: 'rgba(255,255,255,0.18)', alignItems: 'center', justifyContent: 'center' },
  emTitle: { fontFamily: paFonts.black, fontSize: 16, color: '#fff' },
  emSub: { fontFamily: paFonts.regular, fontSize: 12, color: 'rgba(255,255,255,0.9)', marginTop: 2 },
  heading: { fontFamily: paFonts.black, fontSize: 20, color: pa.ink, marginBottom: 12 },
  row: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'stretch', marginBottom: GAP },
  card: {
    backgroundColor: '#FFFFFF',
    borderRadius: 16,
    borderWidth: 1,
    borderColor: pa.line,
    overflow: 'hidden',
    shadowColor: '#000',
    shadowOpacity: 0.06,
    shadowRadius: 8,
    shadowOffset: { width: 0, height: 3 },
    elevation: 2,
  },
  cardBody: { paddingHorizontal: 12, paddingTop: 10, paddingBottom: 12 },
  cardTitle: { fontFamily: paFonts.black, fontSize: 15, lineHeight: 19, color: pa.ink },
  cardText: { fontFamily: paFonts.regular, fontSize: 12, lineHeight: 17, color: pa.muted, marginTop: 4 },
});
