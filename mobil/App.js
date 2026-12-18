import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { SafeAreaProvider, useSafeAreaInsets } from 'react-native-safe-area-context';
import { ActivityIndicator, Alert, Animated, Easing, FlatList, Image, Keyboard, KeyboardAvoidingView, Linking, Modal, Platform, Pressable, RefreshControl, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { CameraView, useCameraPermissions } from 'expo-camera';
import { StatusBar } from 'expo-status-bar';
import NetInfo from '@react-native-community/netinfo';
import * as Crypto from 'expo-crypto';
import * as Api from './src/api';
import * as Depo from './src/depo';
import * as Q from './src/queue';
import { kuyruguGonder } from './src/esitle';
import { aramaAdresi, whatsappAdresi } from './src/telefon';
import { barkodlaBul, urunAra, gorselAdresi } from './src/urunbul';

const CANLI = 'https://demirtasyapi.rf.gd';
const para = (v) => { const n = Number(v); return Number.isFinite(n) ? n.toLocaleString('tr-TR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' ₺' : '—'; };
const SIP_DURUM = { onay_bekliyor: 'Onay bekliyor', onaylandi: 'Onaylandı', sevk_edildi: 'Sevk edildi', kismi_sevk: 'Kısmi sevk', faturalandi: 'Faturalandı', iptal: 'İptal' };
const R = { cimento: '#E9EBEC', lacivert: '#17222D', sari: '#F2B705', tugla: '#A63D2A', yesil: '#2E7A57', beyaz: '#fff' };
const C = { zemin: '#eef1f6', lacivert: '#0f1b2d', sari: '#F2B705', yazi: '#0f1b2d', soluk: '#64748b', cizgi: '#e3e8ef', yesil: '#15803d', kirmizi: '#dc2626', mavi: '#2563eb', turuncu: '#ea580c' };
const kisaTarih = (t) => String(t || '').split('-').reverse().join('.');
const GUN = ['Paz', 'Pzt', 'Sal', 'Çar', 'Per', 'Cum', 'Cmt'];
const bugun = () => { const d = new Date(); const p = (n) => String(n).padStart(2, '0'); return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}`; };
const DURUM = { bekliyor: 'Gönderilmeyi bekliyor', gonderildi: 'Gönderildi', hata: 'Hata — düzeltin' };

function Dugme({ ad, onPress, renk = R.lacivert, devre }) {
  return <Pressable onPress={onPress} disabled={devre} style={[s.dugme, { backgroundColor: devre ? '#999' : renk }]}><Text style={[s.dugmeYazi, renk === R.sari && { color: R.lacivert }]}>{ad}</Text></Pressable>;
}

function Isik({ renk, boyut, x, y, dx, dy, sure }) {
  const t = useRef(new Animated.Value(0)).current;
  useEffect(() => {
    const d = Animated.loop(Animated.sequence([
      Animated.timing(t, { toValue: 1, duration: sure, easing: Easing.inOut(Easing.sin), useNativeDriver: true }),
      Animated.timing(t, { toValue: 0, duration: sure, easing: Easing.inOut(Easing.sin), useNativeDriver: true }),
    ]));
    d.start(); return () => d.stop();
  }, [t, sure]);
  const katman = [1, 0.78, 0.6, 0.45, 0.32, 0.2];
  return (
    <Animated.View pointerEvents="none" style={{ position: 'absolute', left: x - boyut / 2, top: y - boyut / 2, width: boyut, height: boyut, alignItems: 'center', justifyContent: 'center',
      transform: [{ translateX: t.interpolate({ inputRange: [0, 1], outputRange: [0, dx] }) }, { translateY: t.interpolate({ inputRange: [0, 1], outputRange: [0, dy] }) }, { scale: t.interpolate({ inputRange: [0, 1], outputRange: [1, 1.18] }) }] }}>
      {katman.map((k, i) => (<View key={i} style={{ position: 'absolute', width: boyut * k, height: boyut * k, borderRadius: boyut, backgroundColor: renk, opacity: 0.07 }} />))}
    </Animated.View>
  );
}

function ArkaPlan() {
  return (
    <View style={StyleSheet.absoluteFill} pointerEvents="none">
      <View style={[StyleSheet.absoluteFill, { backgroundColor: '#0b1624' }]} />
      <Isik renk="#F2B705" boyut={520} x={380} y={120} dx={-90} dy={140} sure={7000} />
      <Isik renk="#2f6fd6" boyut={620} x={30} y={820} dx={120} dy={-120} sure={9000} />
      <Isik renk="#e8590c" boyut={420} x={360} y={900} dx={-100} dy={-80} sure={8000} />
      <Isik renk="#17a2b8" boyut={380} x={40} y={260} dx={90} dy={100} sure={10000} />
    </View>
  );
}

function Giris({ onGiris }) {
  const [sunucu, setSunucu] = useState(CANLI);
  const [ka, setKa] = useState(''); const [pw, setPw] = useState(''); const [goster, setGoster] = useState(false);
  const [mesgul, setMesgul] = useState(false); const [hata, setHata] = useState(''); const [ayar, setAyar] = useState(false);
  const [klavye, setKlavye] = useState(false);
  useEffect(() => { Depo.sunucuOku().then((v) => { if (v) setSunucu(v); }); }, []);
  useEffect(() => {
    const a = Keyboard.addListener(Platform.OS === 'ios' ? 'keyboardWillShow' : 'keyboardDidShow', () => setKlavye(true));
    const k = Keyboard.addListener(Platform.OS === 'ios' ? 'keyboardWillHide' : 'keyboardDidHide', () => setKlavye(false));
    return () => { a.remove(); k.remove(); };
  }, []);
  async function gir() {
    setMesgul(true); setHata('');
    try {
      const adres = sunucu.trim().replace(/\/+$/, '');
      const y = await Api.giris(adres, ka.trim(), pw);
      if (!y.token || !y.kullanici) throw new Error('Sunucu geçerli bir giriş yanıtı vermedi.');
      await Depo.sunucuYaz(adres);
      await onGiris({ sunucu: adres, token: y.token, kullanici: y.kullanici });
    } catch (e) { setHata(e.message); } finally { setMesgul(false); }
  }
  return (
    <View style={s.girisKok}><ArkaPlan />
    <KeyboardAvoidingView style={s.girisAlan} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
    <ScrollView style={s.girisAlan} contentContainerStyle={[s.girisIc, klavye && { justifyContent: 'flex-start', paddingTop: 48 }]} keyboardShouldPersistTaps="handled" keyboardDismissMode="interactive">
      <View style={[s.logoKutu, klavye && { width: 56, height: 56, borderRadius: 16, marginBottom: 10 }]}><Text style={[s.logoYazi, klavye && { fontSize: 20 }]}>DY</Text></View>
      <Text style={[s.gBaslik, klavye && { fontSize: 22 }]}>Demirtaş Yapı Market</Text>
      {!klavye && <Text style={s.gAlt}>SAHA SATIŞ UYGULAMASI</Text>}
      {klavye && <View style={{ height: 16 }} />}
      <View style={s.gKart}>
        <Text style={s.gEtiket}>Kullanıcı adı</Text>
        <TextInput style={s.gGirdi} value={ka} onChangeText={setKa} autoCapitalize="none" autoCorrect={false} textContentType="username" placeholder="kullanıcı adınız" placeholderTextColor="#9aa5b1" />
        <Text style={s.gEtiket}>Parola</Text>
        <View style={s.gParola}>
          <TextInput style={[s.gGirdi, { flex: 1, marginBottom: 0 }]} value={pw} onChangeText={setPw} secureTextEntry={!goster} autoCapitalize="none" textContentType="password" onSubmitEditing={gir} placeholder="••••••••" placeholderTextColor="#9aa5b1" />
          <Pressable style={s.gGoster} onPress={() => setGoster((g) => !g)}><Text style={s.gGosterYazi}>{goster ? 'Gizle' : 'Göster'}</Text></Pressable>
        </View>
        {!!hata && <Text style={s.hata}>{hata}</Text>}
        <Pressable onPress={gir} disabled={mesgul || !ka || !pw} style={[s.gDugme, (mesgul || !ka || !pw) && s.gDugmeKapali]}>
          <Text style={[s.gDugmeYazi, (mesgul || !ka || !pw) && { color: '#8a7a3a' }]}>{mesgul ? 'Giriş yapılıyor…' : 'Giriş yap'}</Text>
        </Pressable>
      </View>
      <Pressable onPress={() => setAyar((a) => !a)}><Text style={s.gBaglanti}>{ayar ? 'Sunucu ayarını gizle' : 'Sunucu: ' + sunucu.replace(/^https?:\/\//, '') + ' · değiştir'}</Text></Pressable>
      {ayar && (
        <View style={s.gKart}>
          <Text style={s.gEtiket}>Sunucu adresi</Text>
          <TextInput style={s.gGirdi} value={sunucu} onChangeText={setSunucu} autoCapitalize="none" autoCorrect={false} keyboardType="url" />
          <Pressable onPress={() => setSunucu(CANLI)}><Text style={s.gGosterYazi}>Canlı adrese döndür</Text></Pressable>
        </View>)}
      <Text style={s.gSurum}>Sürüm 1.1</Text>
    </ScrollView></KeyboardAvoidingView></View>
  );
}

function Sayfa({ acik, baslik, kapat, children }) {
  return (
    <Modal visible={acik} animationType="slide" transparent onRequestClose={kapat}>
      <Pressable style={t.perde} onPress={kapat} />
      <View style={t.sayfaKart}>
        <View style={t.tutamac} />
        <View style={t.sayfaUst}><Text style={t.sayfaBaslik}>{baslik}</Text><Pressable onPress={kapat} style={t.kapat}><Text style={t.kapatYazi}>✕</Text></Pressable></View>
        <ScrollView contentContainerStyle={{ paddingBottom: 30 }}>{children}</ScrollView>
      </View>
    </Modal>
  );
}

function Kutu({ ikon, baslik, deger, alt, renk = C.lacivert, zemin = '#eef2ff', onPress }) {
  return (
    <Pressable onPress={onPress} disabled={!onPress} style={({ pressed }) => [t.kutu, pressed && { opacity: 0.75 }]}>
      <View style={[t.kutuIkon, { backgroundColor: zemin }]}><Text style={t.kutuIkonYazi}>{ikon}</Text></View>
      <Text style={t.kutuBaslik}>{baslik}</Text>
      <Text style={[t.kutuDeger, { color: renk }]} numberOfLines={1} adjustsFontSizeToFit>{deger}</Text>
      {!!alt && <Text style={t.kutuAlt} numberOfLines={1}>{alt}</Text>}
      {!!onPress && <Text style={t.kutuOk}>›</Text>}
    </Pressable>
  );
}

function HaftaGrafigi({ hafta }) {
  const [sec, setSec] = useState(null);
  const zaman = useRef(null);
  const en = Math.max(1, ...hafta.map((h) => Number(h.satis) || 0));
  const bas = (i) => { if (zaman.current) clearTimeout(zaman.current); setSec(i); };
  const birak = () => { if (zaman.current) clearTimeout(zaman.current); zaman.current = setTimeout(() => setSec(null), 1800); };
  useEffect(() => () => { if (zaman.current) clearTimeout(zaman.current); }, []);
  const gunAdi = (tarih) => new Date(tarih + 'T00:00:00').toLocaleDateString('tr-TR', { weekday: 'long' });
  const secili = sec !== null ? hafta[sec] : null;
  return (
    <View>
      <View style={t.grafikBaslik}>
        <Text style={t.anaEtiket}>SON 7 GÜN SATIŞ</Text>
        <Text style={t.grafikBilgi}>{secili ? `${gunAdi(secili.tarih)} ${kisaTarih(secili.tarih).slice(0, 5)} · ${para(secili.satis)}` : 'Çubuğa basılı tutun'}</Text>
      </View>
      <View style={t.grafik}>
        {hafta.map((h, i) => {
          const v = Number(h.satis) || 0; const son = i === hafta.length - 1;
          const gun = GUN[new Date(h.tarih + 'T00:00:00').getDay()];
          return (
            <Pressable key={h.tarih} style={t.cubukKolon} onPressIn={() => bas(i)} onPressOut={birak} hitSlop={6}>
              <View style={t.cubukAlan}><View style={[t.cubuk, { height: Math.max(4, (v / en) * 64) }, son && { backgroundColor: C.sari }, sec === i && { backgroundColor: '#fff' }]} /></View>
              <Text style={[t.cubukGun, son && { color: C.sari, fontWeight: '800' }, sec === i && { color: '#fff', fontWeight: '800' }]}>{gun}</Text>
            </Pressable>);
        })}
      </View>
    </View>
  );
}

const saatYaz = (d) => { const x = new Date(d); return isNaN(x) ? '' : x.toLocaleTimeString('tr-TR', { hour: '2-digit', minute: '2-digit' }); };

function PanelEkrani({ oturum, oturumGecersiz }) {
  const [v, setV] = useState(null); const [hata, setHata] = useState(''); const [yenileniyor, setYenileniyor] = useState(false);
  const [acik, setAcik] = useState(null); const [sonYukleme, setSonYukleme] = useState(null);
  const yukle = useCallback(async () => {
    setYenileniyor(true); setHata('');
    try { setV(await Api.panel(oturum.sunucu, oturum.token)); setSonYukleme(new Date()); }
    catch (e) { if (e.kod === 401) oturumGecersiz(); else setHata(e.kod === 404 ? 'Sunucu bu sürümün panel özelliğini bilmiyor; sunucuyu güncelleyin.' : (e.message || 'Panel yüklenemedi.')); }
    finally { setYenileniyor(false); }
  }, [oturum, oturumGecersiz]);
  useEffect(() => { yukle(); }, [yukle]);
  return (
    <ScrollView style={t.sayfa0} refreshControl={<RefreshControl refreshing={yenileniyor} onRefresh={yukle} tintColor={C.lacivert} />} contentContainerStyle={{ paddingBottom: 28 }}>
      {!!hata && <View style={t.hataKutu}><Text style={t.hataYazi}>{hata}</Text></View>}
      {!v && !hata && <ActivityIndicator style={{ marginTop: 40 }} />}
      {v && (<>
        <View style={t.ana}>
          <View style={t.anaUst}>
            <View style={{ flex: 1 }}>
              <Text style={t.anaEtiket}>BUGÜNKÜ SATIŞ</Text>
              <Text style={t.anaDeger} numberOfLines={1} adjustsFontSizeToFit>{para(v.gunluk_satis)}</Text>
              <Text style={t.anaAlt}>{v.bugun_siparis} sipariş · {kisaTarih(v.tarih)}</Text>
            </View>
            <View style={t.anaSag}>
              <Text style={t.anaEtiket}>TAHSİLAT</Text>
              <Text style={t.anaTahsilat} numberOfLines={1} adjustsFontSizeToFit>{para(v.gunluk_tahsilat)}</Text>
            </View>
          </View>
          <View style={t.ayrac} />
          <HaftaGrafigi hafta={v.hafta || []} />
        </View>
        <Text style={t.sonGuncelleme}>{yenileniyor ? 'Yenileniyor…' : `Son güncelleme ${saatYaz(sonYukleme)} · yenilemek için aşağı çekin`}</Text>

        <View style={t.izgara}>
          <Kutu ikon="📈" baslik="Bu ay satış" deger={para(v.aylik_satis)} zemin="#fef3c7" />
          <Kutu ikon="💵" baslik="Bu ay tahsilat" deger={para(v.aylik_tahsilat)} renk={C.yesil} zemin="#dcfce7" />
          <Kutu ikon="📥" baslik="Toplam alacak" deger={para(v.alacak)} alt={`Portföyde çek ${para(v.portfoy_cek)}`} zemin="#dbeafe" />
          <Kutu ikon="📤" baslik="Tedarikçiye borç" deger={para(v.borc)} renk={C.kirmizi} zemin="#fee2e2" />
          <Kutu ikon="⏳" baslik="Onay bekleyen" deger={String(v.onay_bekleyen)} alt={v.onay_bekleyen ? 'Listeyi gör' : 'Hepsi onaylı'} renk={v.onay_bekleyen ? C.turuncu : C.yesil} zemin="#ffedd5" onPress={v.onay_bekleyen ? () => setAcik('onay') : undefined} />
          <Kutu ikon="📦" baslik="Kritik stok" deger={String(v.kritik_stok)} alt={v.kritik_stok ? 'Listeyi gör' : 'Stoklar yeterli'} renk={v.kritik_stok ? C.kirmizi : C.yesil} zemin="#fee2e2" onPress={v.kritik_stok ? () => setAcik('kritik') : undefined} />
        </View>

        <Text style={t.bolumBaslik2}>Son siparişler</Text>
        <View style={t.liste}>
          {v.son_siparisler.length === 0 && <Text style={t.soluk2}>Henüz sipariş yok.</Text>}
          {v.son_siparisler.map((x, i) => (
            <View key={x.belge_no} style={[t.satir, i > 0 && t.satirCizgi]}>
              <View style={{ flex: 1 }}><Text style={t.satirAd} numberOfLines={1}>{x.musteri}</Text><Text style={t.soluk2}>{x.belge_no} · {kisaTarih(x.tarih)}</Text></View>
              <View style={{ alignItems: 'flex-end' }}><Text style={t.satirTutar}>{para(x.toplam)}</Text><Text style={[t.durumEtiket, x.durum === 'onay_bekliyor' && { color: C.turuncu }]}>{SIP_DURUMA(x.durum)}</Text></View>
            </View>))}
        </View>

        {v.en_borclular.length > 0 && (<>
          <Text style={t.bolumBaslik2}>En çok borcu olan müşteriler</Text>
          <View style={t.liste}>
            {v.en_borclular.map((x, i) => (
              <View key={i} style={[t.satir, i > 0 && t.satirCizgi]}>
                <View style={[t.sira]}><Text style={t.siraYazi}>{i + 1}</Text></View>
                <Text style={[t.satirAd, { flex: 1 }]} numberOfLines={1}>{x.unvan}</Text>
                <Text style={[t.satirTutar, { color: C.kirmizi }]}>{para(x.bakiye)}</Text>
              </View>))}
          </View>
        </>)}
      </>)}

      <Sayfa acik={acik === 'kritik'} baslik={`Kritik stok · ${v ? v.kritik_stok : 0} ürün`} kapat={() => setAcik(null)}>
        {v && v.kritik_liste.map((x) => (
          <View key={x.stok_kodu} style={t.sheetSatir}>
            <View style={{ flex: 1 }}><Text style={t.satirAd} numberOfLines={2}>{x.ad}</Text><Text style={t.soluk2}>{x.stok_kodu} · Kritik seviye {x.kritik} {x.birim}</Text></View>
            <View style={[t.chip, t.chipKirmizi]}><Text style={[t.chipYazi, { color: C.kirmizi }]}>{x.stok} {x.birim}</Text></View>
          </View>))}
      </Sayfa>
      <Sayfa acik={acik === 'onay'} baslik={`Onay bekleyen siparişler · ${v ? v.onay_bekleyen : 0}`} kapat={() => setAcik(null)}>
        {v && v.onay_liste.map((x) => (
          <View key={x.belge_no} style={t.sheetSatir}>
            <View style={{ flex: 1 }}><Text style={t.satirAd} numberOfLines={1}>{x.musteri}</Text><Text style={t.soluk2}>{x.belge_no} · {kisaTarih(x.tarih)}</Text></View>
            <Text style={t.satirTutar}>{para(x.toplam)}</Text>
          </View>))}
        <Text style={[t.soluk2, { marginTop: 12 }]}>Onaylamak için web panelini kullanın.</Text>
      </Sayfa>
    </ScrollView>
  );
}
const SIP_DURUMA = (d) => SIP_DURUM[d] || d;

function UrunFoto({ sunucu, urun, boyut = 44 }) {
  const adres = gorselAdresi(sunucu, urun && urun.gorsel);
  const kutu = { width: boyut, height: boyut, borderRadius: 12, marginRight: 12 };
  return adres
    ? <Image source={{ uri: adres }} style={[kutu, { backgroundColor: '#eef0f2' }]} resizeMode="cover" />
    : <View style={[kutu, s.fotoYok]}><Text style={[s.fotoYokYazi, { opacity: 0.5, fontSize: Math.round(boyut * 0.42) }]}>🖼️</Text></View>;
}

function BarkodOkuyucu({ acik, kapat, okundu }) {
  const [izin, izinIste] = useCameraPermissions();
  const kilit = useRef(false);
  useEffect(() => { if (acik) kilit.current = false; }, [acik]);
  useEffect(() => { if (acik && izin && !izin.granted && izin.canAskAgain) izinIste(); }, [acik, izin, izinIste]);
  return (
    <Modal visible={acik} animationType="slide" onRequestClose={kapat}>
      <View style={s.kameraKok}>
        {izin && izin.granted ? (
          <CameraView
            style={StyleSheet.absoluteFill} facing="back"
            barcodeScannerSettings={{ barcodeTypes: ['ean13', 'ean8', 'upc_a', 'upc_e', 'code128', 'code39', 'itf14'] }}
            onBarcodeScanned={(r) => { if (kilit.current || !r || !r.data) return; kilit.current = true; okundu(String(r.data), () => { kilit.current = false; }); }}
          />
        ) : (
          <View style={s.merkez}>
            <Text style={s.kameraYazi}>Barkod okutmak için kamera izni gerekir.</Text>
            {izin && izin.canAskAgain !== false ? <Dugme ad="Kamera iznini ver" onPress={izinIste} renk={R.sari} /> : <Text style={s.kameraYazi}>İzni telefon Ayarlar → Uygulamalar → Demirtaş Satış bölümünden açın.</Text>}
          </View>
        )}
        <View style={s.kameraUst} pointerEvents="none"><Text style={s.kameraYazi}>Barkodu çerçevenin ortasına tutun</Text></View>
        <View style={s.kameraAlt}><Dugme ad="Kapat" onPress={kapat} /></View>
      </View>
    </Modal>
  );
}

function YeniSiparis({ onbellek, kuyrukEkle, sunucu }) {
  const [cari, setCari] = useState(null); const [ara, setAra] = useState(''); const [uAra, setUAra] = useState('');
  const [kalemler, setKalemler] = useState([]); const [kamera, setKamera] = useState(false); const [not, setNot] = useState('');
  const musteriler = useMemo(() => onbellek.musteriler.filter((m) => (m.unvan + m.kod).toLocaleLowerCase('tr').includes(ara.toLocaleLowerCase('tr'))).slice(0, 40), [onbellek.musteriler, ara]);
  const urunler = useMemo(() => urunAra(onbellek.urunler, uAra), [onbellek.urunler, uAra]);
  function ekle(u) { setKalemler((k) => Q.kalemleriBirlestir([...k, { urun_id: u.id, ad: u.ad, miktar: '1', birim: '', gorsel: u.gorsel || null }])); setUAra(''); }
  function miktarDegis(i, v) { setKalemler((k) => k.map((x, j) => (j === i ? { ...x, miktar: v } : x))); }
  function artir(i, d) {
    setKalemler((k) => {
      const sayi = parseFloat(String(k[i].miktar).replace(',', '.')) || 0;
      const yeni = Math.round((sayi + d) * 1000) / 1000;
      if (yeni <= 0) return k.filter((_, j) => j !== i);
      return k.map((x, j) => (j === i ? { ...x, miktar: String(yeni) } : x));
    });
  }
  function barkodOkundu(kod, tekrar) {
    const u = barkodlaBul(onbellek.urunler, kod);
    if (u) { ekle(u); setKamera(false); setNot(`Eklendi: ${u.ad}`); return; }
    Alert.alert('Ürün bulunamadı', `"${kod}" ile eşleşen ürün yok. Elle aramayı deneyin.`, [{ text: 'Tamam', onPress: tekrar }]);
  }
  const [kaydediyor, setKaydediyor] = useState(false);
  async function kaydet() {
    if (kaydediyor) return;
    setKaydediyor(true);
    try {
      const anahtar = Q.yeniAnahtar(await Crypto.getRandomBytesAsync(16)); // anahtar bir kez üretilir
      const girdi = Q.girdiOlustur({ anahtar, cari, kalemler, tarih: bugun(), simdi: Date.now() });
      await kuyrukEkle(girdi); // kuyruğa yazar ve hemen göndermeyi dener
      const son = (await Depo.kuyrukOku()).find((g) => g.istemci_anahtar === girdi.istemci_anahtar);
      const musteri = cari.unvan;
      setCari(null); setKalemler([]); setAra(''); setNot('');
      if (son && son.durum === 'gonderildi') Alert.alert('Sipariş kaydedildi ✓', `${son.belge_no ? 'Belge no: ' + son.belge_no + '\n' : ''}${musteri}`);
      else if (son && son.durum === 'hata') Alert.alert('Sipariş reddedildi', (son.mesaj || 'Sunucu siparişi kabul etmedi.') + '\nKuyruk sekmesinden ayrıntıyı görebilirsiniz.');
      else Alert.alert('Kuyruğa alındı', 'Şu an sunucuya ulaşılamıyor. Sipariş telefonda güvende; bağlantı gelince otomatik gönderilir.');
    } catch (e) { Alert.alert('Kaydedilemedi', e.message); }
    finally { setKaydediyor(false); }
  }
  if (!cari) return (
    <View style={t.sayfa}>
      <Text style={t.bolumBaslik}>Müşteri seçin <Text style={t.soluk}>· {onbellek.musteriler.length} kayıt</Text></Text>
      <View style={t.aramaKutu}><Text style={t.aramaIkon}>🔍</Text><TextInput style={t.aramaGirdi} value={ara} onChangeText={setAra} placeholder="Ünvan veya kod ara" placeholderTextColor="#94a3b8" /></View>
      <FlatList data={musteriler} keyExtractor={(m) => String(m.id)} keyboardShouldPersistTaps="handled" contentContainerStyle={{ paddingBottom: 24 }} renderItem={({ item }) => {
        const borc = Number(item.bakiye) > 0;
        return (
          <Pressable style={({ pressed }) => [t.musteri, pressed && { opacity: 0.7 }]} onPress={() => setCari(item)}>
            <View style={t.avatar}><Text style={t.avatarYazi}>{(item.unvan || '?').slice(0, 1).toLocaleUpperCase('tr')}</Text></View>
            <View style={{ flex: 1 }}>
              <Text style={t.musteriAd} numberOfLines={1}>{item.unvan}</Text>
              <Text style={t.soluk} numberOfLines={1}>{item.kod} · {item.il || '—'}{item.durum !== 'aktif' ? ' · ' + item.durum.toUpperCase() : ''}</Text>
              {!!item.uyari_notu && <Text style={t.uyariNot} numberOfLines={1}>⚠ {item.uyari_notu}</Text>}
            </View>
            <View style={[t.chip, borc ? t.chipKirmizi : t.chipYesil]}><Text style={[t.chipYazi, { color: borc ? C.kirmizi : C.yesil }]}>{para(item.bakiye)}</Text></View>
          </Pressable>);
      }} />
    </View>
  );
  return (
    <ScrollView style={t.sayfa} keyboardShouldPersistTaps="handled" contentContainerStyle={{ paddingBottom: 28 }}>
      <BarkodOkuyucu acik={kamera} kapat={() => setKamera(false)} okundu={barkodOkundu} />
      <View style={t.secili}>
        <View style={[t.avatar, { backgroundColor: C.sari }]}><Text style={[t.avatarYazi, { color: C.lacivert }]}>{(cari.unvan || '?').slice(0, 1).toLocaleUpperCase('tr')}</Text></View>
        <View style={{ flex: 1 }}>
          <Text style={t.seciliAd} numberOfLines={2}>{cari.unvan}</Text>
          <Text style={t.seciliAlt}>Bakiye {para(cari.bakiye)} · Risk {cari.risk === 'limitsiz' ? 'limitsiz' : cari.risk === 'tanimsiz' ? 'tanımsız' : para(cari.risk)}</Text>
        </View>
        <Pressable onPress={() => setCari(null)} style={t.degistir}><Text style={t.degistirYazi}>Değiştir</Text></Pressable>
      </View>
      {(aramaAdresi(cari.telefon) || whatsappAdresi(cari.telefon)) ? (
        <View style={t.iletisim}>
          <Pressable style={t.iletisimDugme} onPress={() => Linking.openURL(aramaAdresi(cari.telefon)).catch(() => Alert.alert('Aranamadı', 'Bu cihazdan arama yapılamıyor.'))}><Text style={t.iletisimYazi}>📞 Ara</Text></Pressable>
          <Pressable style={[t.iletisimDugme, { backgroundColor: '#dcfce7' }]} onPress={() => Linking.openURL(whatsappAdresi(cari.telefon)).catch(() => Alert.alert('Açılamadı', 'WhatsApp açılamadı.'))}><Text style={[t.iletisimYazi, { color: '#15803d' }]}>💬 WhatsApp</Text></Pressable>
          <Text style={[t.soluk, { alignSelf: 'center', flexShrink: 1 }]} numberOfLines={1}>{cari.telefon}</Text>
        </View>) : null}
      <Text style={t.bolumBaslik}>Ürün ekle</Text>
      <View style={t.araSatir}>
        <View style={[t.aramaKutu, { flex: 1, marginBottom: 0 }]}><Text style={t.aramaIkon}>🔍</Text><TextInput style={t.aramaGirdi} value={uAra} onChangeText={setUAra} placeholder="Ad, stok kodu veya barkod" placeholderTextColor="#94a3b8" /></View>
        <Pressable style={t.okut} onPress={() => setKamera(true)} accessibilityLabel="Barkod okut"><Text style={t.okutIkon}>▥</Text><Text style={t.okutYazi}>Okut</Text></Pressable>
      </View>
      {!!not && <Text style={t.basari}>✓ {not}</Text>}
      {urunler.map((u) => (
        <Pressable key={u.id} style={({ pressed }) => [t.urun, pressed && { opacity: 0.7 }]} onPress={() => ekle(u)}>
          <UrunFoto sunucu={sunucu} urun={u} boyut={48} />
          <View style={{ flex: 1 }}><Text style={t.musteriAd} numberOfLines={2}>{u.ad}</Text><Text style={t.soluk}>{u.stok_kodu} · Stok {u.stok} {u.birim}</Text></View>
          <View style={t.arti}><Text style={t.artiYazi}>+</Text></View>
        </Pressable>))}
      <Text style={t.bolumBaslik}>Sepet {kalemler.length > 0 && <Text style={t.soluk}>· {kalemler.length} kalem</Text>}</Text>
      {kalemler.length === 0 && <View style={t.bos}><Text style={t.bosIkon}>🛒</Text><Text style={t.soluk}>Henüz ürün eklenmedi. Arayın ya da barkod okutun.</Text></View>}
      {kalemler.map((k, i) => (
        <View key={k.urun_id + ':' + i} style={t.kalem}>
          <UrunFoto sunucu={sunucu} urun={k} boyut={44} />
          <Text style={[t.musteriAd, { flex: 1 }]} numberOfLines={2}>{k.ad}</Text>
          <View style={t.adet}>
            <Pressable style={t.adetDugme} onPress={() => artir(i, -1)}><Text style={t.adetYazi}>−</Text></Pressable>
            <TextInput style={t.adetGirdi} value={k.miktar} onChangeText={(v) => miktarDegis(i, v)} keyboardType="decimal-pad" />
            <Pressable style={t.adetDugme} onPress={() => artir(i, 1)}><Text style={t.adetYazi}>+</Text></Pressable>
          </View>
        </View>))}
      <Text style={[t.soluk, { marginTop: 6 }]}>Fiyat ve toplam sunucuda güncel liste fiyatıyla hesaplanır.</Text>
      <Pressable onPress={kaydet} disabled={kalemler.length === 0 || kaydediyor} style={[t.anaDugme, (kalemler.length === 0 || kaydediyor) && t.anaDugmeKapali]}>
        <Text style={t.anaDugmeYazi}>{kaydediyor ? 'Gönderiliyor…' : 'Siparişi kaydet'}</Text>
      </Pressable>
    </ScrollView>
  );
}

function UrunlerEkrani({ onbellek, sunucu, yenile, yenileniyor }) {
  const [ara, setAra] = useState(''); const [kamera, setKamera] = useState(false); const [secili, setSecili] = useState(null);
  const liste = useMemo(() => (ara.trim().length >= 2 ? urunAra(onbellek.urunler, ara, 80) : onbellek.urunler.slice(0, 80)), [onbellek.urunler, ara]);
  function okundu(kod, tekrar) {
    const u = barkodlaBul(onbellek.urunler, kod);
    if (u) { setKamera(false); setSecili(u); return; }
    Alert.alert('Ürün bulunamadı', `"${kod}" ile eşleşen ürün yok.`, [{ text: 'Tamam', onPress: tekrar }]);
  }
  const adres = secili ? gorselAdresi(sunucu, secili.gorsel) : null;
  return (
    <View style={t.sayfa}>
      <BarkodOkuyucu acik={kamera} kapat={() => setKamera(false)} okundu={okundu} />
      <View style={t.araSatir}>
        <View style={[t.aramaKutu, { flex: 1, marginBottom: 0 }]}><Text style={t.aramaIkon}>🔍</Text><TextInput style={t.aramaGirdi} value={ara} onChangeText={setAra} placeholder="Ürün adı, kod veya barkod" placeholderTextColor="#94a3b8" /></View>
        <Pressable style={t.okut} onPress={() => setKamera(true)}><Text style={t.okutIkon}>▥</Text><Text style={t.okutYazi}>Okut</Text></Pressable>
      </View>
      <Text style={[t.soluk, { marginBottom: 8 }]}>{ara.trim().length >= 2 ? `${liste.length} sonuç` : `${onbellek.urunler.length} ürün · aramak için yazın`}{onbellek.zaman ? ` · güncelleme ${saatYaz(onbellek.zaman)}` : ''}</Text>
      <FlatList data={liste} keyExtractor={(u) => String(u.id)} keyboardShouldPersistTaps="handled" contentContainerStyle={{ paddingBottom: 24 }}
        refreshControl={<RefreshControl refreshing={!!yenileniyor} onRefresh={yenile} tintColor={C.lacivert} />}
        ListEmptyComponent={<View style={t.bos}><Text style={t.bosIkon}>📦</Text><Text style={t.soluk}>Ürün bulunamadı.</Text></View>}
        renderItem={({ item }) => (
          <Pressable style={({ pressed }) => [t.urun, pressed && { opacity: 0.7 }]} onPress={() => setSecili(item)}>
            <UrunFoto sunucu={sunucu} urun={item} boyut={64} />
            <View style={{ flex: 1 }}>
              <Text style={t.musteriAd} numberOfLines={2}>{item.ad}</Text>
              <Text style={t.soluk}>{item.stok_kodu}</Text>
              <Text style={t.fiyat}>{item.fiyat ? para(item.fiyat) : '—'} <Text style={t.soluk}>/ {item.birim}</Text></Text>
            </View>
            <View style={[t.chip, Number(String(item.stok).replace(',', '.')) <= 0 ? t.chipKirmizi : t.chipYesil]}><Text style={[t.chipYazi, { color: Number(String(item.stok).replace(',', '.')) <= 0 ? C.kirmizi : C.yesil }]}>{item.stok}</Text></View>
          </Pressable>)} />
      <Sayfa acik={!!secili} baslik={secili ? secili.ad : ''} kapat={() => setSecili(null)}>
        {secili && (<>
          {adres ? <Image source={{ uri: adres }} style={t.buyukFoto} resizeMode="contain" /> : <View style={[t.buyukFoto, t.fotoYok2]}><Text style={t.bosIkon}>📦</Text><Text style={t.soluk}>Fotoğraf yok</Text></View>}
          <View style={t.bilgiIzgara}>
            <View style={t.bilgiKutu}><Text style={t.kutuBaslik}>Satış fiyatı (KDV hariç)</Text><Text style={t.bilgiDeger}>{secili.fiyat ? para(secili.fiyat) : '—'}</Text></View>
            <View style={t.bilgiKutu}><Text style={t.kutuBaslik}>Stok</Text><Text style={t.bilgiDeger}>{secili.stok} {secili.birim}</Text></View>
            <View style={t.bilgiKutu}><Text style={t.kutuBaslik}>KDV</Text><Text style={t.bilgiDeger}>%{secili.kdv}</Text></View>
            <View style={t.bilgiKutu}><Text style={t.kutuBaslik}>Stok kodu</Text><Text style={t.bilgiDeger}>{secili.stok_kodu}</Text></View>
          </View>
          {!!secili.barkod && <Text style={[t.soluk, { marginTop: 10 }]}>Barkod: {secili.barkod}</Text>}
          {secili.alt_birimler && secili.alt_birimler.length > 0 && (<>
            <Text style={t.bolumBaslik}>Alt birimler</Text>
            {secili.alt_birimler.map((b) => (<Text key={b.birim} style={t.soluk}>1 {b.birim} = {b.pay}/{b.payda} {secili.birim}</Text>))}
          </>)}
        </>)}
      </Sayfa>
    </View>
  );
}

function KuyrukEkrani({ kuyruk, gonder, gonderiyor, hataYeniden, temizle }) {
  const RENK = { bekliyor: [C.turuncu, '#ffedd5'], gonderildi: [C.yesil, '#dcfce7'], hata: [C.kirmizi, '#fee2e2'] };
  return (
    <View style={t.sayfa}>
      <Pressable onPress={gonder} disabled={gonderiyor} style={[t.anaDugme, { marginTop: 0 }, gonderiyor && t.anaDugmeKapali]}><Text style={t.anaDugmeYazi}>{gonderiyor ? 'Gönderiliyor…' : 'Şimdi gönder'}</Text></Pressable>
      <FlatList data={[...kuyruk].reverse()} keyExtractor={(g) => g.istemci_anahtar} contentContainerStyle={{ paddingBottom: 28 }}
        ListEmptyComponent={<View style={t.bos}><Text style={t.bosIkon}>📭</Text><Text style={t.soluk}>Kuyruk boş.</Text></View>}
        renderItem={({ item }) => { const [fg, bg] = RENK[item.durum] || RENK.bekliyor; return (
          <View style={t.kuyrukKart}>
            <View style={{ flexDirection: 'row', alignItems: 'center' }}>
              <Text style={[t.musteriAd, { flex: 1 }]} numberOfLines={1}>{item.cari_unvan}</Text>
              <View style={[t.chip, { backgroundColor: bg }]}><Text style={[t.chipYazi, { color: fg }]}>{DURUM[item.durum]}</Text></View>
            </View>
            <Text style={t.soluk}>{item.kalemler.length} kalem · {kisaTarih(item.tarih)}{item.belge_no ? ` · ${item.belge_no}` : ''}{item.deneme ? ` · ${item.deneme} deneme` : ''}</Text>
            {!!item.mesaj && <Text style={t.uyariNot}>{item.mesaj}</Text>}
            {item.durum === 'hata' && <Pressable onPress={() => hataYeniden(item.istemci_anahtar)}><Text style={t.baglanti2}>Yeniden dene</Text></Pressable>}
          </View>); }} />
      <Pressable onPress={temizle}><Text style={[t.baglanti2, { textAlign: 'center' }]}>Gönderilenleri listeden temizle</Text></Pressable>
    </View>
  );
}

export default function App() {
  return <SafeAreaProvider><Uygulama /></SafeAreaProvider>;
}

function Uygulama() {
  const kenar = useSafeAreaInsets();
  const [hazir, setHazir] = useState(false); const [oturum, setOturum] = useState(null);
  const [onbellek, setOnbellek] = useState({ musteriler: [], urunler: [], zaman: null });
  const [kuyruk, setKuyruk] = useState([]); const [sekme, setSekme] = useState(null);
  const [cevrimici, setCevrimici] = useState(true); const [gonderiyor, setGonderiyor] = useState(false); const [bilgi, setBilgi] = useState('');
  const oturumRef = useRef(null); oturumRef.current = oturum;
  const patron = !!(oturum && oturum.kullanici && oturum.kullanici.rol === 'patron');
  const aktifSekme = sekme || (patron ? 'panel' : 'yeni');

  useEffect(() => { (async () => { setOturum(await Depo.oturumOku()); setOnbellek(await Depo.onbellekOku()); setKuyruk(await Depo.kuyrukOku()); setHazir(true); })(); }, []);

  const oturumuKapat = useCallback(async (mesaj) => { await Depo.oturumSil(); setOturum(null); if (mesaj) Alert.alert('Oturum', mesaj); }, []);

  const gecersiz = useCallback(() => oturumuKapat('Oturum geçersiz.'), [oturumuKapat]);

  const esitle = useCallback(async () => {
    const o = oturumRef.current; if (!o) return;
    setGonderiyor(true);
    try {
      const r = await kuyruguGonder(o);
      setKuyruk(await Depo.kuyrukOku());
      if (r.oturumGecersiz) { await oturumuKapat('Oturum süresi doldu. Bekleyen siparişler cihazda saklanıyor; yeniden giriş yapınca gönderilir.'); return; }
      if (r.cevrimdisi) setBilgi('Sunucuya ulaşılamadı; siparişler cihazda bekliyor.');
      else {
        try { const y = await Api.senkron(o.sunucu, o.token); const yeni = { musteriler: y.musteriler, urunler: y.urunler, zaman: y.sunucu_zamani }; setOnbellek(yeni); await Depo.onbellekYaz(yeni); setBilgi(''); }
        catch (e) { if (e.kod === 401) await oturumuKapat('Oturum geçersiz.'); }
      }
    } finally { setGonderiyor(false); }
  }, [oturumuKapat]);

  // Bağlantı gelince otomatik gönder
  useEffect(() => {
    const abone = NetInfo.addEventListener((d) => { const var_ = !!d.isConnected && d.isInternetReachable !== false; setCevrimici(var_); if (var_) esitle(); });
    return () => abone();
  }, [esitle]);
  useEffect(() => { if (oturum) esitle(); }, [oturum, esitle]);

  const kuyrukEkle = useCallback(async (g) => {
    const yeni = [...(await Depo.kuyrukOku()), g]; await Depo.kuyrukYaz(yeni); setKuyruk(yeni); await esitle();
  }, [esitle]);
  const guncelle = async (yeni) => { await Depo.kuyrukYaz(yeni); setKuyruk(yeni); };

  if (!hazir) return <View style={s.merkez}><ActivityIndicator /></View>;
  const bekleyen = Q.beklenenler(kuyruk).length;
  if (!oturum) return (<View style={s.girisKok}><StatusBar style="light" /><Giris onGiris={async (o) => { await Depo.oturumYaz(o); setOturum(o); }} /></View>);
  const ad = (oturum.kullanici.ad_soyad || '').split(' ')[0];
  const tarihYazi = new Date().toLocaleDateString('tr-TR', { weekday: 'long', day: 'numeric', month: 'long' });
  const cikis = () => Alert.alert('Çıkış', bekleyen ? `${bekleyen} gönderilmemiş sipariş cihazda kalır.` : 'Çıkış yapılsın mı?', [{ text: 'Vazgeç' }, { text: 'Çıkış', onPress: async () => { try { await Api.cikis(oturum.sunucu, oturum.token); } catch (e) { /* çevrimdışıysa yerel çıkış */ } await oturumuKapat(); } }]);
  const SEKMELER = [...(patron ? [['panel', '🏠', 'Panel']] : []), ['urunler', '📦', 'Ürünler'], ['yeni', '🛒', 'Sipariş'], ['kuyruk', '📤', 'Kuyruk']];
  return (
    <View style={t.kok}>
      <StatusBar style="light" />
      <View style={[t.hero, { paddingTop: 12 + kenar.top }]}>
        <View style={[StyleSheet.absoluteFill, { overflow: 'hidden' }]} pointerEvents="none">
          <View style={[StyleSheet.absoluteFill, { backgroundColor: '#0b1624' }]} />
          <Isik renk="#F2B705" boyut={300} x={330} y={20} dx={-40} dy={30} sure={7000} />
          <Isik renk="#2f6fd6" boyut={340} x={30} y={110} dx={50} dy={-20} sure={9000} />
        </View>
        <View style={t.heroSatir}>
          <View style={t.heroLogo}><Text style={t.heroLogoYazi}>DY</Text></View>
          <View style={{ flex: 1 }}>
            <Text style={t.heroSelam}>Merhaba, {ad}</Text>
            <Text style={t.heroTarih}>{tarihYazi}</Text>
          </View>
          <View style={[t.durumHap, !cevrimici && { backgroundColor: 'rgba(242,183,5,.2)' }]}><View style={[t.nokta, { backgroundColor: cevrimici ? '#22c55e' : C.sari }]} /><Text style={t.durumYazi}>{cevrimici ? 'Çevrimiçi' : 'Çevrimdışı'}</Text></View>
        </View>
      </View>
      {!!bilgi && <Text style={t.bilgi}>{bilgi}</Text>}
      {onbellek.zaman === null && <Text style={t.bilgi}>Müşteri/ürün listesi henüz indirilmedi; internete bağlanın.</Text>}
      <View style={{ flex: 1 }}>
        {aktifSekme === 'panel' && patron ? <PanelEkrani oturum={oturum} oturumGecersiz={gecersiz} />
          : aktifSekme === 'urunler'
          ? <UrunlerEkrani onbellek={onbellek} sunucu={oturum.sunucu} yenile={esitle} yenileniyor={gonderiyor} />
          : aktifSekme === 'yeni'
          ? <YeniSiparis onbellek={onbellek} kuyrukEkle={kuyrukEkle} sunucu={oturum.sunucu} />
          : <KuyrukEkrani kuyruk={kuyruk} gonder={esitle} gonderiyor={gonderiyor} hataYeniden={(a) => guncelle(Q.hatayiYenidenKuyrugaAl(kuyruk, a)).then(esitle)} temizle={() => guncelle(Q.temizle(kuyruk))} />}
      </View>
      <View style={[t.tabKap, { paddingBottom: Math.max(kenar.bottom, 10) }]}>
        <View style={t.tabBar}>
          {SEKMELER.map(([k, ikon, ad2]) => (
            <Pressable key={k} style={[t.tab, aktifSekme === k && t.tabAktif]} onPress={() => setSekme(k)}>
              <View><Text style={t.tabIkon}>{ikon}</Text>{k === 'kuyruk' && bekleyen > 0 && <View style={t.rozet}><Text style={t.rozetYazi}>{bekleyen}</Text></View>}</View>
              <Text style={[t.tabYazi, aktifSekme === k && t.tabYaziAktif]}>{ad2}</Text>
            </Pressable>))}
          <Pressable style={t.tab} onPress={cikis}><Text style={t.tabIkon}>🚪</Text><Text style={t.tabYazi}>Çıkış</Text></Pressable>
        </View>
      </View>
    </View>
  );
}

const s = StyleSheet.create({
  kok: { flex: 1, backgroundColor: R.cimento }, sayfa: { flex: 1, padding: 16 }, merkez: { flexGrow: 1, justifyContent: 'center', padding: 24 },
  ust: { backgroundColor: R.lacivert, padding: 16, paddingTop: 36 }, ustYazi: { color: R.beyaz, fontSize: 20, fontWeight: '700' }, ustAlt: { color: '#cbd2d8', fontSize: 13 },
  baslik: { fontSize: 24, fontWeight: '800', color: R.lacivert }, alt: { color: '#555', marginBottom: 24 },
  etiket: { fontWeight: '600', color: R.lacivert, marginTop: 12, marginBottom: 4 }, girdi: { backgroundColor: R.beyaz, borderWidth: 1, borderColor: '#b9c0c6', borderRadius: 10, padding: 10, fontSize: 16, marginBottom: 8 },
  dugme: { padding: 15, alignItems: 'center', marginVertical: 12, borderRadius: 14 }, dugmeYazi: { color: R.beyaz, fontWeight: '700', fontSize: 16 },
  hata: { color: R.tugla, marginVertical: 8 }, bilgi: { backgroundColor: R.sari, padding: 8, color: R.lacivert },
  satir: { backgroundColor: R.beyaz, padding: 12, marginBottom: 8, borderLeftWidth: 4, borderLeftColor: R.sari, borderRadius: 10 }, satirBaslik: { fontWeight: '700', color: R.lacivert, fontSize: 15 },
  satirAlt: { color: '#555', fontSize: 13, marginTop: 2 }, uyari: { color: R.tugla, fontSize: 13, marginTop: 4 }, baglanti: { color: R.lacivert, textDecorationLine: 'underline', marginVertical: 6 },
  kalem: { flexDirection: 'row', alignItems: 'center', backgroundColor: R.beyaz, padding: 8, marginBottom: 6, borderRadius: 10 },
  kart: { backgroundColor: R.beyaz, padding: 12, borderRadius: 10, marginBottom: 4, borderLeftWidth: 4, borderLeftColor: R.sari },
  araSatir: { flexDirection: 'row', alignItems: 'center', gap: 8, marginBottom: 8 },
  barkodDugme: { backgroundColor: R.lacivert, paddingHorizontal: 14, justifyContent: 'center', borderRadius: 10, alignSelf: 'stretch' }, barkodDugmeYazi: { color: R.beyaz, fontWeight: '700' },
  urunSatir: { flexDirection: 'row', alignItems: 'center', backgroundColor: R.beyaz, padding: 8, marginBottom: 6, borderRadius: 10 }, arti: { fontSize: 26, color: R.lacivert, fontWeight: '700', paddingHorizontal: 8 },
  fotoYok: { backgroundColor: '#dfe3e6', alignItems: 'center', justifyContent: 'center' }, fotoYokYazi: { color: '#5b6670', fontWeight: '800', fontSize: 16 },
  adetDugme: { width: 34, height: 34, borderRadius: 8, backgroundColor: '#e3e6e9', alignItems: 'center', justifyContent: 'center' }, adetYazi: { fontSize: 20, fontWeight: '700', color: R.lacivert },
  adetGirdi: { width: 56, height: 34, textAlign: 'center', backgroundColor: R.beyaz, borderWidth: 1, borderColor: '#b9c0c6', borderRadius: 8, marginHorizontal: 4, padding: 0, fontSize: 16 },
  basari: { color: R.yesil, fontWeight: '600', marginBottom: 6 },
  girisKok: { flex: 1, backgroundColor: '#0b1624' }, girisAlan: { flex: 1 }, girisIc: { flexGrow: 1, justifyContent: 'center', alignItems: 'stretch', padding: 24 },
  gBaslik: { color: R.beyaz, fontSize: 28, fontWeight: '800', textAlign: 'center' }, gAlt: { color: R.sari, fontSize: 12, fontWeight: '700', letterSpacing: 2, textAlign: 'center', marginTop: 6, marginBottom: 28 },
  gKart: { backgroundColor: 'rgba(255,255,255,0.96)', borderRadius: 20, padding: 20, marginBottom: 16, shadowColor: '#000', shadowOpacity: 0.35, shadowRadius: 20, shadowOffset: { width: 0, height: 10 }, elevation: 12 }, gEtiket: { color: R.lacivert, fontWeight: '700', fontSize: 13, marginBottom: 6, marginTop: 4 },
  gGirdi: { backgroundColor: '#f1f3f5', borderRadius: 12, paddingHorizontal: 14, paddingVertical: 13, fontSize: 16, marginBottom: 14, color: R.lacivert }, gParola: { flexDirection: 'row', alignItems: 'center', marginBottom: 14 },
  gGoster: { marginLeft: 8, paddingHorizontal: 12, paddingVertical: 12, borderRadius: 12, borderWidth: 1, borderColor: '#cfd6dd', backgroundColor: '#fff' }, gGosterYazi: { color: R.lacivert, fontWeight: '700', fontSize: 13 },
  gDugme: { backgroundColor: R.sari, borderRadius: 14, paddingVertical: 16, alignItems: 'center', marginTop: 6, shadowColor: R.sari, shadowOpacity: 0.5, shadowRadius: 12, shadowOffset: { width: 0, height: 4 }, elevation: 6 }, gDugmeKapali: { backgroundColor: '#f4e3a1', shadowOpacity: 0, elevation: 0 }, gDugmeYazi: { color: R.lacivert, fontWeight: '800', fontSize: 17 },
  gBaglanti: { color: '#c3cfdb', textAlign: 'center', fontSize: 13, marginVertical: 8 }, gSurum: { color: '#5f7185', textAlign: 'center', fontSize: 12, marginTop: 18 },
  logoKutu: { width: 84, height: 84, borderRadius: 22, backgroundColor: R.sari, alignItems: 'center', justifyContent: 'center', alignSelf: 'center', marginBottom: 18 }, logoYazi: { fontSize: 26, fontWeight: '900', color: R.lacivert },
  girisKart: { backgroundColor: R.beyaz, borderRadius: 14, padding: 16, marginBottom: 14 }, goster: { paddingHorizontal: 12, justifyContent: 'center' }, baglantiKucuk: { color: R.lacivert, textDecorationLine: 'underline', marginVertical: 8, fontSize: 13 },
  panelTarih: { fontSize: 18, fontWeight: '800', color: R.lacivert, marginBottom: 8 }, izgara: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginBottom: 8 },
  ozetKutu: { flexBasis: '48%', flexGrow: 1, backgroundColor: R.beyaz, borderRadius: 12, padding: 12, borderLeftWidth: 4, borderLeftColor: R.sari }, ozetBaslik: { color: '#555', fontSize: 12, fontWeight: '600' }, ozetDeger: { fontSize: 19, fontWeight: '800', color: R.lacivert, marginTop: 4 },
  kameraKok: { flex: 1, backgroundColor: '#000' }, kameraUst: { position: 'absolute', top: 60, left: 0, right: 0, alignItems: 'center' }, kameraYazi: { color: R.beyaz, fontSize: 16, textAlign: 'center', backgroundColor: 'rgba(0,0,0,.45)', padding: 8, borderRadius: 8 }, kameraAlt: { position: 'absolute', bottom: 30, left: 24, right: 24 },
  sekmeler: { flexDirection: 'row', backgroundColor: R.lacivert }, sekme: { flex: 1, flexBasis: 0, paddingVertical: 14, paddingHorizontal: 2, alignItems: 'center' }, sekmeAktif: { borderTopWidth: 3, borderTopColor: R.sari }, sekmeYazi: { color: R.beyaz, fontWeight: '600', fontSize: 13, textAlign: 'center' },
});

const t = StyleSheet.create({
  kok: { flex: 1, backgroundColor: C.zemin },
  hero: { backgroundColor: '#0b1624', paddingHorizontal: 18, paddingBottom: 26, borderBottomLeftRadius: 28, borderBottomRightRadius: 28, overflow: 'hidden' },
  heroSatir: { flexDirection: 'row', alignItems: 'center', gap: 12 },
  heroLogo: { width: 44, height: 44, borderRadius: 13, backgroundColor: C.sari, alignItems: 'center', justifyContent: 'center' }, heroLogoYazi: { fontWeight: '900', fontSize: 16, color: C.lacivert },
  heroSelam: { color: '#fff', fontSize: 19, fontWeight: '800' }, heroTarih: { color: '#9fb0c0', fontSize: 12, marginTop: 2, textTransform: 'capitalize' },
  durumHap: { flexDirection: 'row', alignItems: 'center', backgroundColor: 'rgba(255,255,255,.1)', paddingHorizontal: 10, paddingVertical: 6, borderRadius: 20, gap: 6 }, nokta: { width: 8, height: 8, borderRadius: 4 }, durumYazi: { color: '#fff', fontSize: 12, fontWeight: '600' },
  bilgi: { backgroundColor: C.sari, paddingVertical: 8, paddingHorizontal: 16, color: C.lacivert, fontWeight: '600', fontSize: 13 },
  sayfa: { flex: 1, paddingHorizontal: 16, paddingTop: 16 }, sayfa0: { flex: 1, paddingHorizontal: 16 },
  // panel
  ana: { backgroundColor: C.lacivert, borderRadius: 22, padding: 18, marginTop: 14, marginBottom: 14, shadowColor: '#000', shadowOpacity: 0.25, shadowRadius: 18, shadowOffset: { width: 0, height: 8 }, elevation: 8 },
  anaUst: { flexDirection: 'row', alignItems: 'flex-end', gap: 12 }, anaSag: { alignItems: 'flex-end', maxWidth: '42%' },
  anaEtiket: { color: '#8aa0b6', fontSize: 11, fontWeight: '700', letterSpacing: 1.4 }, anaDeger: { color: '#fff', fontSize: 32, fontWeight: '900', marginTop: 4 }, anaTahsilat: { color: '#4ade80', fontSize: 20, fontWeight: '800', marginTop: 4 }, anaAlt: { color: '#9fb0c0', fontSize: 12, marginTop: 2 },
  ayrac: { height: 1, backgroundColor: 'rgba(255,255,255,.1)', marginVertical: 14 },
  grafikBaslik: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }, grafikBilgi: { color: C.sari, fontSize: 12, fontWeight: '700' },
  grafik: { flexDirection: 'row', alignItems: 'flex-end', justifyContent: 'space-between', marginTop: 10 }, cubukKolon: { flex: 1, alignItems: 'center' }, cubukAlan: { height: 68, justifyContent: 'flex-end' },
  cubuk: { width: 22, borderRadius: 6, backgroundColor: 'rgba(255,255,255,.22)' }, cubukGun: { color: '#8aa0b6', fontSize: 11, marginTop: 6 },
  izgara: { flexDirection: 'row', flexWrap: 'wrap', gap: 10, marginBottom: 6 },
  kutu: { flexBasis: '47.5%', flexGrow: 1, backgroundColor: '#fff', borderRadius: 18, padding: 14, shadowColor: '#1e293b', shadowOpacity: 0.07, shadowRadius: 10, shadowOffset: { width: 0, height: 3 }, elevation: 2 },
  kutuIkon: { width: 36, height: 36, borderRadius: 12, alignItems: 'center', justifyContent: 'center', marginBottom: 10 }, kutuIkonYazi: { fontSize: 18 },
  kutuBaslik: { color: C.soluk, fontSize: 12, fontWeight: '600' }, kutuDeger: { fontSize: 19, fontWeight: '800', marginTop: 3 }, kutuAlt: { color: C.soluk, fontSize: 11, marginTop: 3 }, kutuOk: { position: 'absolute', right: 12, top: 10, color: '#94a3b8', fontSize: 22, fontWeight: '700' },
  bolumBaslik2: { fontSize: 16, fontWeight: '800', color: C.yazi, marginTop: 20, marginBottom: 8 },
  liste: { backgroundColor: '#fff', borderRadius: 18, paddingHorizontal: 14, paddingVertical: 4, shadowColor: '#1e293b', shadowOpacity: 0.06, shadowRadius: 10, shadowOffset: { width: 0, height: 3 }, elevation: 2 },
  satir: { flexDirection: 'row', alignItems: 'center', paddingVertical: 12, gap: 10 }, satirCizgi: { borderTopWidth: 1, borderTopColor: C.cizgi },
  satirAd: { fontSize: 14, fontWeight: '700', color: C.yazi }, satirTutar: { fontSize: 14, fontWeight: '800', color: C.yazi }, soluk2: { color: C.soluk, fontSize: 12, marginTop: 2 }, durumEtiket: { fontSize: 11, color: C.soluk, marginTop: 2, fontWeight: '600' },
  sira: { width: 26, height: 26, borderRadius: 13, backgroundColor: '#fee2e2', alignItems: 'center', justifyContent: 'center' }, siraYazi: { color: C.kirmizi, fontWeight: '800', fontSize: 12 },
  hataKutu: { backgroundColor: '#fee2e2', borderRadius: 14, padding: 14, marginTop: 16 }, hataYazi: { color: C.kirmizi, fontWeight: '600' },
  // alt sayfa
  perde: { flex: 1, backgroundColor: 'rgba(11,22,36,.55)' }, sayfaKart: { backgroundColor: '#fff', borderTopLeftRadius: 26, borderTopRightRadius: 26, paddingHorizontal: 18, paddingTop: 10, maxHeight: '78%' },
  tutamac: { alignSelf: 'center', width: 44, height: 5, borderRadius: 3, backgroundColor: '#d5dbe3', marginBottom: 12 }, sayfaUst: { flexDirection: 'row', alignItems: 'center', marginBottom: 6 }, sayfaBaslik: { flex: 1, fontSize: 18, fontWeight: '800', color: C.yazi },
  kapat: { width: 34, height: 34, borderRadius: 17, backgroundColor: '#eef1f6', alignItems: 'center', justifyContent: 'center' }, kapatYazi: { color: C.soluk, fontWeight: '700' },
  sheetSatir: { flexDirection: 'row', alignItems: 'center', gap: 10, paddingVertical: 13, borderTopWidth: 1, borderTopColor: C.cizgi },
  chip: { paddingHorizontal: 10, paddingVertical: 5, borderRadius: 20 }, chipKirmizi: { backgroundColor: '#fee2e2' }, chipYesil: { backgroundColor: '#dcfce7' }, chipYazi: { fontSize: 12, fontWeight: '800' },
  // siparis
  bolumBaslik: { fontSize: 16, fontWeight: '800', color: C.yazi, marginTop: 14, marginBottom: 8 }, soluk: { color: C.soluk, fontSize: 12, fontWeight: '500' },
  aramaKutu: { flexDirection: 'row', alignItems: 'center', backgroundColor: '#fff', borderRadius: 14, paddingHorizontal: 12, marginBottom: 10, borderWidth: 1, borderColor: C.cizgi }, aramaIkon: { fontSize: 15, marginRight: 8 }, aramaGirdi: { flex: 1, paddingVertical: 13, fontSize: 15, color: C.yazi },
  musteri: { flexDirection: 'row', alignItems: 'center', backgroundColor: '#fff', borderRadius: 16, padding: 12, marginBottom: 8, gap: 12, shadowColor: '#1e293b', shadowOpacity: 0.05, shadowRadius: 8, shadowOffset: { width: 0, height: 2 }, elevation: 1 },
  avatar: { width: 42, height: 42, borderRadius: 14, backgroundColor: C.lacivert, alignItems: 'center', justifyContent: 'center' }, avatarYazi: { color: C.sari, fontWeight: '900', fontSize: 17 },
  musteriAd: { fontSize: 14, fontWeight: '700', color: C.yazi }, uyariNot: { color: C.kirmizi, fontSize: 12, marginTop: 3, fontWeight: '600' },
  secili: { flexDirection: 'row', alignItems: 'center', backgroundColor: C.lacivert, borderRadius: 18, padding: 14, gap: 12 }, seciliAd: { color: '#fff', fontWeight: '800', fontSize: 15 }, seciliAlt: { color: '#9fb0c0', fontSize: 12, marginTop: 3 },
  degistir: { backgroundColor: 'rgba(255,255,255,.12)', paddingHorizontal: 12, paddingVertical: 8, borderRadius: 12 }, degistirYazi: { color: '#fff', fontWeight: '700', fontSize: 12 },
  araSatir: { flexDirection: 'row', alignItems: 'stretch', gap: 8, marginBottom: 10 },
  okut: { backgroundColor: C.lacivert, borderRadius: 14, paddingHorizontal: 16, alignItems: 'center', justifyContent: 'center' }, okutIkon: { color: C.sari, fontSize: 18, fontWeight: '900' }, okutYazi: { color: '#fff', fontSize: 11, fontWeight: '700', marginTop: 1 },
  basari: { color: C.yesil, fontWeight: '700', marginBottom: 8 },
  urun: { flexDirection: 'row', alignItems: 'center', backgroundColor: '#fff', borderRadius: 16, padding: 10, marginBottom: 8 }, arti: { width: 34, height: 34, borderRadius: 17, backgroundColor: C.sari, alignItems: 'center', justifyContent: 'center' }, artiYazi: { fontSize: 22, fontWeight: '800', color: C.lacivert, marginTop: -2 },
  bos: { alignItems: 'center', paddingVertical: 22, gap: 6 }, bosIkon: { fontSize: 34 },
  kalem: { flexDirection: 'row', alignItems: 'center', backgroundColor: '#fff', borderRadius: 16, padding: 10, marginBottom: 8, gap: 2 },
  adet: { flexDirection: 'row', alignItems: 'center', backgroundColor: '#f1f4f8', borderRadius: 12, padding: 3 }, adetDugme: { width: 32, height: 32, borderRadius: 10, backgroundColor: '#fff', alignItems: 'center', justifyContent: 'center' }, adetYazi: { fontSize: 20, fontWeight: '800', color: C.lacivert, marginTop: -2 },
  adetGirdi: { width: 46, textAlign: 'center', fontSize: 15, fontWeight: '800', color: C.yazi, padding: 0 },
  anaDugme: { backgroundColor: C.sari, borderRadius: 16, paddingVertical: 16, alignItems: 'center', marginTop: 16, shadowColor: C.sari, shadowOpacity: 0.45, shadowRadius: 12, shadowOffset: { width: 0, height: 5 }, elevation: 6 }, anaDugmeKapali: { backgroundColor: '#f4e3a1', shadowOpacity: 0, elevation: 0 }, anaDugmeYazi: { color: C.lacivert, fontWeight: '900', fontSize: 16 },
  kuyrukKart: { backgroundColor: '#fff', borderRadius: 16, padding: 14, marginBottom: 8, gap: 5 }, baglanti2: { color: C.mavi, fontWeight: '700', marginTop: 8, fontSize: 13 },
  fiyat: { fontSize: 14, fontWeight: '800', color: C.yazi, marginTop: 3 },
  buyukFoto: { width: '100%', height: 220, borderRadius: 16, backgroundColor: '#f1f4f8', marginTop: 4 }, fotoYok2: { alignItems: 'center', justifyContent: 'center', gap: 6 },
  bilgiIzgara: { flexDirection: 'row', flexWrap: 'wrap', gap: 10, marginTop: 14 }, bilgiKutu: { flexBasis: '47%', flexGrow: 1, backgroundColor: '#f1f4f8', borderRadius: 14, padding: 12 }, bilgiDeger: { fontSize: 16, fontWeight: '800', color: C.yazi, marginTop: 4 },
  iletisim: { flexDirection: 'row', gap: 8, marginTop: 10, alignItems: 'center' }, iletisimDugme: { backgroundColor: '#e0ecff', borderRadius: 12, paddingVertical: 9, paddingHorizontal: 14 }, iletisimYazi: { fontWeight: '800', color: '#1d4ed8', fontSize: 13 },
  sonGuncelleme: { textAlign: 'center', color: '#64748b', fontSize: 12, marginTop: 8 },
  // alt sekmeler
  tabKap: { backgroundColor: C.zemin, paddingHorizontal: 14, paddingTop: 8 },
  tabBar: { flexDirection: 'row', backgroundColor: '#fff', borderRadius: 24, padding: 6, shadowColor: '#0b1624', shadowOpacity: 0.18, shadowRadius: 18, shadowOffset: { width: 0, height: 8 }, elevation: 14 },
  tab: { flex: 1, alignItems: 'center', paddingVertical: 8, borderRadius: 18 }, tabAktif: { backgroundColor: C.lacivert }, tabIkon: { fontSize: 20 }, tabYazi: { fontSize: 11, fontWeight: '700', color: C.soluk, marginTop: 2 }, tabYaziAktif: { color: C.sari },
  rozet: { position: 'absolute', right: -10, top: -4, backgroundColor: C.kirmizi, minWidth: 18, height: 18, borderRadius: 9, alignItems: 'center', justifyContent: 'center', paddingHorizontal: 4 }, rozetYazi: { color: '#fff', fontSize: 10, fontWeight: '800' },
});
