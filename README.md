# Demirtaş Yapı Market — ön muhasebe, stok ve saha satış sistemi

Sivas'ta toptan yapı market ve hırdavat satan bir firma için hazırladığımız ofis sistemi: cari hesaplar, stok, sipariş → irsaliye → fatura → tahsilat zinciri, satın alma, kasa/banka ve yönetim raporları. Satışçı, depocu ve muhasebe için telefon uygulaması da var.

PHP 8.2+ (framework yok) ve MySQL/MariaDB ile yazıldı. Web arayüzü sunucuda çizilir; mobil uygulama `mobil/` klasöründe (React Native / Expo).

Bu sayfa kısa özettir. Mimari kararlar, varsayımlar, API uçları, mobil sürüm geçmişi ve test ayrıntıları için [`docs/TEKNIK_NOTLAR.md`](docs/TEKNIK_NOTLAR.md), modül modül durum için [`docs/OZELLIK_DURUMU.md`](docs/OZELLIK_DURUMU.md).

## Bağlantılar
| | |
|---|---|
| Canlı sistem | https://demirtasyapi.rf.gd |
| Tanıtım sayfası | https://demirtasyapi.rf.gd/tanitim/ |
| Kaynak kod | https://github.com/ElifBuket/demirtas-yapi-market |
| Android uygulaması (APK, sürüm 1.4.1) | https://expo.dev/accounts/elfbkt_1/projects/demirtas-satis/builds/b7e50786-56dc-474f-ae13-d24a8b01ed32 |

Dört rol için deneme kullanıcıları (patron, muhasebe, depo, satışçı) ve parolaları teslim e-postasındadır; güvenlik nedeniyle bu dosyaya yazılmadı.

## Bu proje nasıl geliştirildi? (yapay zekâ kullanımı)
Bu projeyi Bilgisayar Mühendisliği'nden yeni mezun olarak ben (Elif Buket Duman) hazırladım; geliştirmeyi **Claude (Anthropic) ile birlikte**, 72 saat boyunca adım adım ilerleyerek yaptık. İşin araştırmasını, ürün ve tasarım fikirlerini ben belirledim; başka siteleri ve benzer sistemleri kendim inceledim. Kodu birlikte geliştirdik: Claude kodun büyük bölümünü yazdı, ben ne istediğimizi söyledim, çıkanları değerlendirdim, kendi bilgisayarımda, iPhone ve Android telefonlarda ve canlı sunucuda çalıştırıp denedim, bulduğum hataları ve eksikleri geri bildirdim, düzeltmeleri birlikte yaptık. Hosting kurulumu, veritabanı aktarımı, dosya yüklemeleri, GitHub ve testlerin çalıştırılması benim hesaplarımda, benim elimle yapıldı.

Modüller arası bağlantıları ve otomatik testleri bu süreçte Claude ile öğrendim ve öğrenmeye devam ediyorum. Son iş kuralı değişikliğinde (onay bekleyen siparişlerin risk limitine dahil edilmesi) eksiği ben fark ettim, birlikte düzelttik, canlıda denedim.

## Neler var
- **Cari hesaplar:** müşteri ve tedarikçi kartları, ekstre (PDF/CSV), vade yaşlandırması, risk limiti. Limit aşılırsa sipariş patron onayına düşer.
- **Stok:** iki depo, mal kabul, transfer, sayım, kritik stok uyarısı, birim çevrimi (torba/kg, ton/kg gibi). Stok miktarı hep hareketlerden hesaplanır, elle değiştirilmez.
- **Satış:** sipariş → irsaliye (stok düşer) → fatura (cariye borç yazılır) → tahsilat. Kısmi sevkiyat, iskonto, satış iadesi ve fatura iptali var.
- **Satın alma:** tedarikçi siparişi, kısmi mal kabul, tedarikçi faturası eşleştirmesi, ödeme ve ödeme iptali.
- **Kasa ve banka:** hesaplar, tahsilatın doğru hesaba işlenmesi, virman, hesap ekstresi.
- **e-Fatura:** UBL-TR 1.2 XML üretilir ve GİB'in resmî şemasına (XSD) karşı doğrulanır. Gönderim yok (aşağıya bakın).
- **Yönetim paneli:** günlük/aylık satış ve tahsilat, kârlılık, 30 günlük beklenen tahsilat, KDV özeti, satışçı performansı.
- **Asistan:** "bu ay en çok borcu olan müşteriler" gibi soruları yanıtlar. Yalnızca okuyabilir, hiçbir kaydı değiştiremez.
- **İşlem kaydı:** kim neyi ne zaman değiştirdi, silinemez; kayıtlar birbirine hash zinciriyle bağlıdır, sonradan bozulursa ekranda görünür.
- **Barkod:** ürün kartından Code 128 etiketi yazdırılır; barkod web'de fotoğrafla, mobilde kamerayla okutulur.

### Roller
| Rol | Web | Mobil |
|---|---|---|
| Patron | her şey, onay ve ayarlar | panel, ürünler, sipariş, siparişleri onaylama |
| Muhasebe | cari, fatura, tahsilat, kasa, raporlar | panel, müşteri ekstresi, tahsilat |
| Depo | stok, ürün, mal kabul, satın alma | ürünler, barkodla stok işlemi (mal kabul, sayım, transfer) |
| Satışçı | kendi müşterileri, sipariş | ürünler, sipariş (internet yokken de) |

Yetki her istekte sunucuda denetlenir; menüde gizlemek tek başına yeterli sayılmadı.

## Mobil uygulama
Tek uygulama, giriş yapanın rolüne göre ekranlar değişir. Sipariş ve depo stok işlemleri internet yokken telefonda saklanır, bağlantı gelince sırayla ve tekrarsız gönderilir (her işlemin tek kullanımlık bir anahtarı var, sunucu aynı anahtarı ikinci kez kaydetmez). Çalıştırma:
```
cd mobil
npm install
npx expo start        # telefonda Expo Go ile QR okutulur
```
APK için: `eas build -p android --profile apk` (Expo hesabı gerekir). Sürüm geçmişi ve API ayrıntıları `docs/TEKNIK_NOTLAR.md` içinde.

## Kurulum (yerel)
1. XAMPP/Laragon ile PHP 8.2+ ve MySQL çalıştırın; `php-mysql`, `php-zip`, `php-xml`, `php-mbstring` açık olmalı.
2. Veritabanı: `CREATE DATABASE demirtas CHARACTER SET utf8mb4 COLLATE utf8mb4_turkish_ci;`
3. Gerekirse ortam değişkenleri: `DB_HOST DB_PORT DB_NAME DB_USER DB_PASS` (varsayılan localhost / demirtas / root / boş).
4. Şema ve eski kayıtların aktarımı: `php import.php demirtas_eski_kayitlar.xlsx --kur` (tekrar çalıştırılabilir, kayıt çoğalmaz).
5. Deneme kullanıcıları: `php scripts/seed_users.php` (rastgele parola üretip ekrana yazar).
6. Sunucu: `php -S 127.0.0.1:8081 -t public public/index.php`. Gerçek kullanımda `public/` web kökü olmalı ve HTTPS şart.

Adım adım Windows kurulumu `KURULUM.md`, canlıya alma `DEPLOY.md` dosyasında.

## Testler
`sh tests/hepsi.sh` (Windows'ta `tests\hepsi.bat`) test veritabanını sıfırdan kurar ve 839 birim/iş kuralı testini çalıştırır. Bunların üstüne sunucu açıkken çalışan HTTP testleri var (güvenlik 97, API 98, satış 100, yönetim 187 kontrol = 482) ve mobil mantık için 37 test (`cd mobil && npm test`). HTTP testleri `_test` ile biten bir veritabanına bağlı sunucuda çalıştırılır; komutlar `docs/TEKNIK_NOTLAR.md` içinde.

Para her yerde tam sayı kuruş olarak tutulur, `float` kullanılmadı. 20.000 rastgele belge bağımsız bir hesapla karşılaştırıldı, kuruş farkı çıkmadı.

## Güvenlik
- Parolalar argon2id ile saklanır. Giriş 5 hatalı denemede 15 dakika kilitlenir.
- Hazırlanmış sorgular, çıktıda kaçırma ve CSP, her POST'ta CSRF jetonu.
- Mobil jetonlar 30 gün geçerlidir, veritabanında yalnızca özeti saklanır, kullanıcı pasife alınınca anında geçersiz olur.
- Asistan ayrı, yalnızca okuma yetkili bir veritabanı kullanıcısıyla çalışacak şekilde tasarlandı (`scripts/ai_readonly.sql`).

## Varsayımlar
VOQA'ya gönderdiğimiz sorulara yanıt gelmediği için kararları kendimiz verdik. Başlıcaları:
- Aynı VKN'li mükerrer carilerde kodlu kayıt esas alındı, diğeri aktarılmadı; atlanan kayıtlar aktarım raporunda.
- Eksi veya belirsiz stok 0 kabul edildi, fiziksel sayım gerekir.
- %18 KDV'li ürünler %20 yapıldı ve rapora yazıldı. Konkordato/kapandı notlu cariler "engelli" yapıldı.
- Açılış bakiyesi ve stok tarihi 31.12.2025 varsayıldı.
- Bir fatura yalnızca aynı siparişin irsaliyelerinden oluşur; her sevkiyata ayrı fatura zorunlu tutulmadı.

Tam liste ve gerekçeleri `docs/TEKNIK_NOTLAR.md` içinde.

## Canlı yayın ve sınırları
Sistem ücretsiz bir hosting (InfinityFree) üzerinde çalışıyor, bu yüzden bazı sınırlar var:
- Hosting veritabanı tetikleyicisi kurmaya izin vermiyor. İşlem kaydının değişmezliği canlıda tetikleyici yerine hash zinciriyle sağlanıyor (engellemez, ama bozulmayı görünür kılar).
- Hosting tarayıcı olmayan istemcilere küçük bir JavaScript sınavı gösteriyor. Mobil uygulama bunu çözüp isteği tekrarlıyor.
- Yapay zekâ asistanı için API anahtarı tanımlı değil; asistan canlıda kural tabanlı modda çalışıyor. Claude ile çalışan kod yazıldı ve sahte API ile test edildi, gerçek çağrı denenmedi.
- Canlıda Avcı Yapı Market adına açılmış bir sipariş → irsaliye → fatura → tahsilat zinciri var (S-2026-000020, FTR-2026-000007, THS-2026-000004) ve mobil depo testinden Kum (Dere) üzerinde birkaç stok hareketi (net etkisi sıfır). Bunlar uçtan uca deneme kayıtlarıdır. Sistem kayıt silmeye izin vermediği için bırakıldı.

## Yapılmayanlar ve sonraki sürüm
- **Resmî e-Fatura gönderimi:** XML hazır, ama mali mühür imzası, özel entegratör sözleşmesi ve GİB test ortamı bağlantısı yok. Bu kısım yazılımdan çok sözleşme ve onay süreci. e-Arşiv de yapılmadı.
- **İki adımlı giriş (2FA):** düşündük, tasarladık, değerlendirmede inceleyen kişi telefon kodu yüzünden giriş yapamayıp takılmasın diye bilerek açmadık. Gerçek kullanımda önerilir.
- **Ücretli altyapı:** gerçek kullanımda günlük otomatik yedek, kesintisiz erişim ve tetikleyiciler için ücretli hosting ya da VPS gerekir.
- **Diğer:** banka ekstresi eşleştirmesi, çoklu para birimli hesaplar, mobilde çevrimdışı müşteri ekstresi.

## Klasörler
```
src/            PHP kodu (Core, Controllers, Services, Api)
views/          sayfa şablonları
public/         web kökü (index.php, assets, uploads)
migrations/     canlıda bir kez çalıştırılan veritabanı değişiklikleri
mobil/          React Native / Expo uygulaması
tests/          testler
scripts/        kullanıcı ve demo veri betikleri
docs/           ayrıntılı notlar, özellik durumu, yapay zekâ beyanı
```
Ayrıntılı notlar: `docs/TEKNIK_NOTLAR.md`, `docs/OZELLIK_DURUMU.md`.
