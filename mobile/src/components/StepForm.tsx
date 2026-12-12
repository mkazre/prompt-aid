import React, { useEffect, useRef } from 'react';
import { Alert, Animated, KeyboardAvoidingView, Platform, Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { Feather } from '@expo/vector-icons';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { PaBrandStrip, PaButton } from './pa';
import { pa, paFonts, paRadius } from '../theme';

export type Step = {
  key: string;
  title: string;
  subtitle?: string;
  /** Return a message to block "Next" (shown as an alert), or null when the step is complete. */
  check?: () => string | null;
  /** Optional steps show a "Skip" link. */
  optional?: boolean;
  content: React.ReactNode;
};

/**
 * A full-screen step form: brand strip, progress bar, "Step 2 of 5", one
 * short group of fields per step, Back / Next pinned at the bottom. The
 * parent owns the field state and the step index, so going back never
 * loses what was typed.
 */
export default function StepForm({
  heading,
  steps,
  index,
  onIndex,
  onExit,
  onFinish,
  finishLabel = 'Create account',
  busy,
}: {
  heading: string;
  steps: Step[];
  index: number;
  onIndex: (i: number) => void;
  onExit: () => void;
  onFinish: () => void;
  finishLabel?: string;
  busy?: boolean;
}) {
  const insets = useSafeAreaInsets();
  const scroller = useRef<ScrollView>(null);
  const progress = useRef(new Animated.Value((index + 1) / steps.length)).current;
  const step = steps[index];
  const last = index === steps.length - 1;

  useEffect(() => {
    Animated.timing(progress, { toValue: (index + 1) / steps.length, duration: 260, useNativeDriver: false }).start();
    scroller.current?.scrollTo({ y: 0, animated: false });
  }, [index, steps.length, progress]);

  function next(skip = false) {
    if (!skip) {
      const problem = step.check?.() ?? null;
      if (problem) {
        Alert.alert('Almost there', problem);
        return;
      }
    }
    if (last) onFinish();
    else onIndex(index + 1);
  }

  function back() {
    if (index === 0) onExit();
    else onIndex(index - 1);
  }

  const width = progress.interpolate({ inputRange: [0, 1], outputRange: ['0%', '100%'] });

  return (
    <View style={[styles.screen, { paddingTop: insets.top }]}>
      <PaBrandStrip />
      <View style={styles.head}>
        <Pressable onPress={back} hitSlop={12} style={styles.backBtn} accessibilityLabel="Back">
          <Feather name="arrow-left" size={20} color={pa.ink} />
        </Pressable>
        <View style={{ flex: 1 }}>
          <Text style={styles.heading} numberOfLines={1}>{heading}</Text>
          <Text style={styles.count}>Step {index + 1} of {steps.length}</Text>
        </View>
        <Pressable onPress={onExit} hitSlop={12} accessibilityLabel="Close">
          <Feather name="x" size={20} color={pa.muted} />
        </Pressable>
      </View>
      <View style={styles.track}>
        <Animated.View style={[styles.fill, { width }]} />
      </View>
      <View style={styles.dots}>
        {steps.map((s, i) => (
          <Text key={s.key} numberOfLines={1} style={[styles.dot, i === index && styles.dotOn, i < index && styles.dotDone]}>
            {i < index ? '✓ ' : ''}{s.title}
          </Text>
        ))}
      </View>

      <KeyboardAvoidingView style={{ flex: 1 }} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
        <ScrollView ref={scroller} contentContainerStyle={styles.body} keyboardShouldPersistTaps="handled">
          <Text style={styles.title}>{step.title}</Text>
          {step.subtitle ? <Text style={styles.subtitle}>{step.subtitle}</Text> : null}
          <View style={styles.card}>{step.content}</View>
        </ScrollView>

        <View style={[styles.foot, { paddingBottom: Math.max(insets.bottom, 12) }]}>
          <PaButton title={index === 0 ? 'Cancel' : 'Back'} variant="ghost" onPress={back} style={{ flex: 1 }} />
          <PaButton title={last ? finishLabel : 'Next'} onPress={() => next()} loading={busy} style={{ flex: 1.6 }} />
        </View>
        {step.optional && !last ? (
          <Text style={[styles.skip, { bottom: Math.max(insets.bottom, 12) + 62 }]} onPress={() => next(true)}>Skip this step</Text>
        ) : null}
      </KeyboardAvoidingView>
    </View>
  );
}

const styles = StyleSheet.create({
  screen: { flex: 1, backgroundColor: pa.paper },
  head: { flexDirection: 'row', alignItems: 'center', gap: 12, paddingHorizontal: 20, paddingTop: 14, paddingBottom: 10 },
  backBtn: { width: 38, height: 38, borderRadius: 19, backgroundColor: pa.surface, borderWidth: 1, borderColor: pa.line, alignItems: 'center', justifyContent: 'center' },
  heading: { fontFamily: paFonts.bold, fontSize: 16, color: pa.ink },
  count: { fontFamily: paFonts.medium, fontSize: 12, color: pa.muted, marginTop: 1 },
  track: { height: 6, marginHorizontal: 20, borderRadius: 3, backgroundColor: pa.line, overflow: 'hidden' },
  fill: { height: 6, borderRadius: 3, backgroundColor: pa.signal },
  dots: { flexDirection: 'row', gap: 10, paddingHorizontal: 20, paddingTop: 8, flexWrap: 'wrap' },
  dot: { fontFamily: paFonts.medium, fontSize: 11, color: pa.muted2 },
  dotOn: { color: pa.signal, fontFamily: paFonts.bold },
  dotDone: { color: pa.go },
  body: { padding: 20, paddingBottom: 90 },
  title: { fontFamily: paFonts.black, fontSize: 24, letterSpacing: -0.4, color: pa.ink },
  subtitle: { fontFamily: paFonts.regular, fontSize: 14, lineHeight: 20, color: pa.muted, marginTop: 4 },
  card: {
    marginTop: 16,
    backgroundColor: pa.surface,
    borderRadius: paRadius.md,
    borderWidth: 1,
    borderColor: pa.lineSoft,
    padding: 18,
    shadowColor: pa.ink,
    shadowOpacity: 0.06,
    shadowRadius: 14,
    shadowOffset: { width: 0, height: 6 },
    elevation: 2,
  },
  foot: { flexDirection: 'row', gap: 10, paddingHorizontal: 20, paddingTop: 12, backgroundColor: pa.paper, borderTopWidth: 1, borderTopColor: pa.line },
  skip: { position: 'absolute', alignSelf: 'center', fontFamily: paFonts.semibold, fontSize: 13, color: pa.muted, paddingHorizontal: 14, paddingVertical: 6, backgroundColor: pa.paper, borderRadius: 999 },
});
