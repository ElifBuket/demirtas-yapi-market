-- İşlem kaydı hash zinciri sütunları. Eski şemayla kurulmuş veritabanında "Zincir yok" uyarısı görünüyorsa bir kez çalıştırın.
-- (MariaDB: sütun zaten varsa hata vermez.) Mevcut kayıtlara dokunmaz; yalnızca bu andan sonraki kayıtlar zincire girer.
ALTER TABLE islem_kaydi
  ADD COLUMN IF NOT EXISTS onceki_hash CHAR(64) NULL,
  ADD COLUMN IF NOT EXISTS hash CHAR(64) NULL;
