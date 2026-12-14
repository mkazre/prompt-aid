import React, { useCallback, useEffect, useMemo, useState } from 'react';
import { FlatList, Image, Pressable, RefreshControl, StyleSheet, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { useFocusEffect } from '@react-navigation/native';
import { api } from '../../api/client';
import { Product } from '../../api/types';
import { PaBadge, PaEmptyState, PaSearchBar, PaTitle } from '../../components/pa';
import { Feather } from '@expo/vector-icons';
import { PaChips } from '../../components/pa/patient-commerce-extras';
import { pa, paFonts, paShadow } from '../../theme';
import { useCart } from '../../context/CartContext';
import WidgetHost from '../../widgets/WidgetHost';

const CATEGORY_OPTIONS = ['All', 'Prescription', 'OTC', 'Devices', 'Vitamins'];

/**
 * Global product catalog browse — matches `shop.html`. Backed by
 * `GET /products` (across all pharmacies), with client-side search +
 * category filtering since the endpoint's `category` filter is exact-match
 * and the mockup's chip set (Prescription / OTC / Devices / Vitamins) is a
 * simplified view over free-text categories seeded on the backend.
 */
export default function ShopScreen({ navigation, route }: any) {
  const insets = useSafeAreaInsets();
  const [products, setProducts] = useState<Product[]>([]);
  const [loading, setLoading] = useState(false);
  const [search, setSearch] = useState('');
  const [category, setCategory] = useState('All');
  // Set by the "Shop by category" widget (or route params from other widgets).
  const [serviceCategory, setServiceCategory] = useState<{ id: number; name: string } | null>(null);
  const [refreshKey, setRefreshKey] = useState(0);
  // The seeded shop banner is the "upload a script" CTA, so the hardcoded row hides while it's on.
  const [bannerOn, setBannerOn] = useState(true);
  const { totalCount, subtotal } = useCart();

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const params: Record<string, string | number> = {};
      if (search) params.search = search;
      if (serviceCategory) params.service_category_id = serviceCategory.id;
      const { data } = await api.get('/products', { params });
      setProducts(data.data);
    } finally {
      setLoading(false);
    }
  }, [search, serviceCategory]);

  const rp = route?.params ?? {};
  useEffect(() => {
    if (rp.categoryId === undefined && rp.search === undefined) return;
    if (rp.categoryId) setServiceCategory({ id: Number(rp.categoryId), name: rp.categoryName ?? 'Category' });
    if (typeof rp.search === 'string') setSearch(rp.search);
    navigation.setParams({ categoryId: undefined, categoryName: undefined, search: undefined });
  }, [rp.categoryId, rp.search]);

  useFocusEffect(useCallback(() => { load(); }, [load]));

  const filtered = useMemo(() => {
    if (category === 'All') return products;
    if (category === 'Prescription') return products.filter((p) => p.requires_prescription);
    if (category === 'OTC') return products.filter((p) => !p.requires_prescription);
    return products.filter((p) => (p.category ?? '').toLowerCase().includes(category.toLowerCase()));
  }, [products, category]);

  return (
    <View style={[styles.container, { paddingTop: insets.top + 14 }]}>
      <PaTitle
        title="Pharmacy"
        right={
          <Pressable onPress={() => navigation.navigate('Checkout')} style={styles.cartBtn} accessibilityLabel={`Cart, ${totalCount} items`}>
            <Feather name="shopping-bag" size={20} color={pa.ink} />
            {totalCount > 0 ? (
              <View style={styles.cartCount}>
                <Text style={styles.cartCountText}>{totalCount > 99 ? '99+' : totalCount}</Text>
              </View>
            ) : null}
          </Pressable>
        }
      />

      <PaSearchBar value={search} onChangeText={setSearch} placeholder="Search medicines & wellness" style={{ marginBottom: 12 }} />

      {!bannerOn ? (
        <Pressable style={({ pressed }) => [styles.scriptRow, pressed && { opacity: 0.9 }]} onPress={() => navigation.navigate('ScriptUpload')}>
          <View style={styles.scriptIcon}>
            <Feather name="camera" size={20} color={pa.ink} />
          </View>
          <View style={{ flex: 1 }}>
            <Text style={styles.scriptTitle}>Upload your prescription</Text>
            <Text style={styles.scriptHint}>Snap a photo – a pharmacist reviews it</Text>
          </View>
          <Feather name="chevron-right" size={18} color="#8A6100" />
        </Pressable>
      ) : null}

      <PaChips options={CATEGORY_OPTIONS} value={category} onChange={setCategory} />
      {serviceCategory ? (
        <Pressable onPress={() => setServiceCategory(null)} style={styles.activeCat}>
          <Text style={styles.activeCatText}>{serviceCategory.name}</Text>
          <Feather name="x" size={13} color="#fff" />
        </Pressable>
      ) : null}

      <FlatList
        data={filtered}
        keyExtractor={(p) => String(p.id)}
        numColumns={2}
        columnWrapperStyle={{ gap: 12 }}
        contentContainerStyle={{ paddingBottom: totalCount > 0 ? 96 : 40, gap: 12 }}
        ListEmptyComponent={!loading ? <PaEmptyState message="No products found." /> : null}
        refreshControl={<RefreshControl refreshing={loading} onRefresh={() => { load(); setRefreshKey((k) => k + 1); }} />}
        ListHeaderComponent={
          <WidgetHost
            screen="shop"
            refreshKey={refreshKey}
            onLoaded={(keys) => setBannerOn(keys.includes('shop_promo_banner'))}
            style={{ marginBottom: 16 }}
            context={{ onCategory: (c) => { setCategory('All'); setServiceCategory(c); } }}
          />
        }
        renderItem={({ item, index }) => {
          const wash = TILE_WASHES[index % TILE_WASHES.length];
          return (
            <Pressable style={({ pressed }) => [styles.tile, pressed && { opacity: 0.9 }]} onPress={() => navigation.navigate('ProductDetail', { product: item })}>
              <View style={[styles.tileArt, { backgroundColor: wash }]}>
                {item.image ? <Image source={{ uri: item.image }} style={styles.tileImage} resizeMode="contain" /> : <Feather name="package" size={26} color={pa.ink} />}
              </View>
              <Text style={styles.tileName} numberOfLines={2}>{item.name}</Text>
              <View style={styles.tileFoot}>
                <Text style={styles.tilePrice}>R {item.price.toFixed(2)}</Text>
                {item.requires_prescription ? <PaBadge tone="stop" label="Rx" /> : <PaBadge tone="go" label="OTC" />}
              </View>
            </Pressable>
          );
        }}
      />

      {totalCount > 0 ? (
        <Pressable onPress={() => navigation.navigate('Checkout')} style={({ pressed }) => [styles.cartBar, pressed && { opacity: 0.92 }]}>
          <Text style={styles.cartBarText}>View cart · {totalCount} item{totalCount === 1 ? '' : 's'}</Text>
          <Text style={styles.cartBarText}>R {subtotal.toFixed(2)}</Text>
        </Pressable>
      ) : null}
    </View>
  );
}

/** Pastel art backgrounds for product tiles (mint, sky, butter, blush). */
const TILE_WASHES = ['#E3F6EE', '#EAF1FE', '#FFF4D6', '#FDECEC'];

const styles = StyleSheet.create({
  container: { flex: 1, backgroundColor: pa.paper, paddingHorizontal: 20 },
  cartBtn: { width: 44, height: 44, borderRadius: 22, backgroundColor: pa.surface, borderWidth: 1, borderColor: pa.line, alignItems: 'center', justifyContent: 'center' },
  cartCount: { position: 'absolute', top: -3, right: -3, minWidth: 19, height: 19, borderRadius: 10, paddingHorizontal: 4, backgroundColor: pa.signal, alignItems: 'center', justifyContent: 'center', borderWidth: 2, borderColor: pa.paper },
  cartCountText: { color: '#fff', fontFamily: paFonts.black, fontSize: 10 },
  scriptRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 12,
    backgroundColor: '#FFF6DB',
    borderWidth: 1,
    borderColor: '#F3DC8F',
    borderRadius: 18,
    paddingHorizontal: 14,
    paddingVertical: 14,
    marginBottom: 14,
  },
  scriptIcon: { width: 44, height: 44, borderRadius: 13, backgroundColor: '#fff', alignItems: 'center', justifyContent: 'center' },
  scriptTitle: { fontFamily: paFonts.black, fontSize: 14.5, color: pa.ink },
  scriptHint: { fontFamily: paFonts.medium, fontSize: 12, color: '#8A6100', marginTop: 2 },
  activeCat: { flexDirection: 'row', alignItems: 'center', gap: 6, alignSelf: 'flex-start', backgroundColor: pa.ink, borderRadius: 999, paddingHorizontal: 12, paddingVertical: 6, marginBottom: 10 },
  activeCatText: { fontFamily: paFonts.bold, fontSize: 12, color: '#fff' },
  tile: { flex: 1, backgroundColor: pa.surface, borderWidth: 1, borderColor: pa.line, borderRadius: 18, padding: 10, ...paShadow, shadowOpacity: 0.05 },
  tileArt: { height: 96, borderRadius: 13, alignItems: 'center', justifyContent: 'center', marginBottom: 10, overflow: 'hidden' },
  tileImage: { width: '80%', height: '80%' },
  tileName: { fontFamily: paFonts.black, fontSize: 13.5, color: pa.ink, lineHeight: 18, minHeight: 36, paddingHorizontal: 2 },
  tileFoot: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', marginTop: 6, paddingHorizontal: 2 },
  tilePrice: { fontFamily: paFonts.black, fontSize: 14, color: pa.ink, fontVariant: ['tabular-nums'] },
  cartBar: {
    position: 'absolute',
    left: 16,
    right: 16,
    bottom: 14,
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    backgroundColor: pa.ink,
    borderRadius: 999,
    paddingHorizontal: 22,
    paddingVertical: 16,
    ...paShadow,
    shadowOpacity: 0.25,
  },
  cartBarText: { fontFamily: paFonts.black, fontSize: 14, color: '#fff' },
});
