-- Canlı veritabanına bir kez uygulanır (phpMyAdmin > SQL). Yeni kurulumlarda schema.sql zaten içerir.
-- Mobil uygulamadan girilen sipariş notu ve teslimat tarihi.
ALTER TABLE siparisler
  ADD COLUMN aciklama VARCHAR(200) NULL AFTER risk_notu,
  ADD COLUMN teslim_tarihi DATE NULL AFTER aciklama;
