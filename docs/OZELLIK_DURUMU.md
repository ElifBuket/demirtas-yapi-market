# Özellik durumu: brif, "böyle bir sistemde olması beklenenler" ve bilinçli sınırlar

Son güncelleme: 19.12.2026. Test: 839 birim/iş kuralı testi + 482 HTTP kontrolü (4 rol), hepsi geçiyor.

## A. Brifte istenen ve yapılanlar
| Brif maddesi | Durum |
|---|---|
| Eski veriyi temizleyip aktarma + aktarım raporu | Yapıldı (tekrar çalıştırılabilir, gerekçeli rapor) |
| Cari kartları, hareketler, **PDF cari ekstre** | Yapıldı (PDF artık sunucuda üretilir) |
| Yaşlandırma 0-30 / 31-60 / 61-90 / 90+ | Yapıldı |
| Dövizli cari (EUR) + TCMB kuru | Yapıldı (TCMB'den çekme, elle giriş; EUR bakiye TL'ye katılmaz, ayrı gösterilir) |
| Stok: iki depo, transfer, sayım, birim çevrimi, kritik stok | Yapıldı |
| Sipariş → irsaliye → fatura zinciri, risk limiti ve patron onayı | Yapıldı |
| Hesap doğruluğu (iskonto, KDV, kuruş) | Yapıldı (tam sayı aritmetiği, 59 hesap testi) |
| e-Fatura XML | Yapıldı (UBL-TR, GİB XSD'ye karşı doğrulandı; imza/entegratör yok) |
| Patron paneli: günlük satış **ve tahsilat**, vadesi geçen alacak, **ürün bazında kârlılık**, 30 gün nakit akışı | Yapıldı (tahsilat ve kârlılık sonradan eklendi) |
| Mobil saha satış uygulaması (müşteri, bakiye/risk, sipariş, çevrimdışı kuyruk) | Yapıldı |
| Mobil: patron paneli, fotoğraflı ürün kataloğu, barkod okutma, sipariş geçmişi/onay/iptal/tekrar, sipariş notu ve teslimat tarihi, müşteri ekstresi, mobil tahsilat | **Eklendi (v1.2)** |
| Yapay zekâ asistanı (salt okunur) | Yapıldı (canlıda kural tabanlı mod) |
| Rol/yetki, işlem kaydı, güvenlik | Yapıldı (argon2id, CSRF, kilitleme, hash zincirli denetim) |

## B. Brifte yazmayan ama bu tür sistemde doğal olarak beklenenler: son eklenenler
| Özellik | Durum |
|---|---|
| Ürün ekleme / düzenleme / pasife alma, barkod, alt birim | **Eklendi** (patron + depo) |
| Yeni müşteri / tedarikçi ekleme (otomatik kod) | **Eklendi** |
| Mal kabul (stoğa giriş) + tedarikçi hesabına borç | **Eklendi** |
| Satış iadesi / alacak dekontu (kısmi-tam, stoğa giriş, cari alacak, ödenmiş kısım avansa döner) | **Eklendi** |
| Satışçı performans raporu + müşteri toplu devri; parola değişince diğer oturumlar düşer | **Eklendi** |
| Satın alma siparişi, kısmi teslim, bekleyen mal kabul merkezi, kritik stoktan öneri | **Eklendi** |
| Tedarikçiye ödeme | **Eklendi** |
| Kullanıcı ekleme, rol değiştirme, pasife alma, parola sıfırlama | **Eklendi** (yalnızca patron) |
| Kullanıcının kendi parolasını değiştirmesi | **Eklendi** |
| Fatura iptali (ters kayıt, silme yok, nedeni kayıtlı) | **Eklendi** (patron) |
| Avans mahsubu (fatura kesilince müşterinin avansı en eski vadeden başlayarak otomatik kapatır) | **Eklendi** |
| Stok ve cari listesini Excel/CSV indirme | **Eklendi** |
| Barkod okutarak / yazarak ürün seçme (sipariş ekranı) | **Eklendi** (USB barkod okuyucu klavye gibi çalışır) |
| Ürünler sayfası (arama, kategori, aktif/pasif, fiyat, stok, kritik uyarı) | **Eklendi** |
| Koyu / açık / cihazı izleyen tema, Profilim sayfası (menüden) | **Eklendi** |
| Panelde hızlı işlemler, kritik stok uyarı listesi, onay bekleyen sipariş uyarısı | **Eklendi** |
| Fatura ve sipariş yazdırma (yazdırmada her zaman açık tema) | **Eklendi** |
| Yazdır/onay düğmeleri (güvenlik başlığı CSP satır içi kodu engellediği için önceden çalışmıyordu) | **Düzeltildi** |
| Sayı girişinde Türkçe biçim: `10.000` = on bin | **Düzeltildi** (önceden 10 TL okunuyordu) |

## C. Kapsam ve teknik notlar
- **Satış iadesi (kısmi/tam, stok + cari + avans) ve e-İade UBL-TR XML'i (tip IADE, BillingReference) var; resmî şemaya karşı doğrulanır, imza/gönderim entegratör aşamasıdır.** Mahsuplu fatura iptal edilirse mahsup geri alınır, tutar müşterinin avansına döner.
- **Tedarikçi faturası girişi, siparişle eşleştirme ve ödeme vadesi var;** EUR bakiyelerin TL karşılığı son kayıtlı kurla gösterilir; KDV %0 desteklenir.
- **Kârlılık tahmindir:** maliyet = ürün kartındaki güncel alış fiyatı (geçmiş alış fiyatı tutulmuyor).
- **e-Fatura:** mali mühür, entegratör, GİB test ortamı, e-Arşiv yok.
- **2FA yok (bilinçli):** kilitlenme riski ve ücretsiz hostingte kod gönderiminin güvenilmezliği nedeniyle eklenmedi.
- **Depo ekleme/silme ekranı yok** (iki depo tanımlı).
- **Canlı yayın için** (ücretli hosting, DB tetikleyicisi, yedekleme, FIRMA_* gerçek bilgileri, HTTPS zorlaması, mobil `usesCleartextTraffic` kapatma, parola rotasyonu): `DEPLOY.md`.

## D. Canlıya alırken bir kez yapılacak
1. Dosyaları yükleyin (FTP) — `public/` web kökü, geri kalanı dışında.
2. phpMyAdmin'de `migrations/2026-12-fatura-iptal.sql` dosyasını çalıştırın (yalnızca yeni `fatura_iptal` tablosu; veriye dokunmaz).
3. Patron ile giriş yapıp **Parolamı değiştir**; deneme kullanıcılarının parolalarını yenileyin veya pasife alın.

## 18.12.2026 eklemeleri
- Ürün görseli (yükle/değiştir/sil, listede küçük resim), satın alma formunda tek kutu tedarikçi + "Satır ekle", Yardım SSS açılır, boş grafik mesajı, Türkçe hareket türleri — var, test edildi.
- Toplu fiyat güncelleme (patron; önizleme + onay, fiyat geçmişi, işlem kaydı), borç hatırlatma mesajı, kritik stoktan sipariş önerisi (düğme), KDV özeti + CSV, uygulama içi kullanım kılavuzu (/yardim) — var, test edildi.
- Ürün stok ekstresi (tarih + depo, yürüyen bakiye, CSV) — var, test edildi.
- Satış iadeleri listesi — var, test edildi.
- Tedarikçi ödemesi geçmişi ve iptali (ters kayıt) — var, test edildi.
- Ürün fiyat geçmişi — var, test edildi.
- Kasa/banka hesapları, hesap ekstresi, virman, tahsilat/ödeme ile bağlantı — var, test edildi. Eski kayıtlar hesaba işlenmez; banka mutabakatı yok.
