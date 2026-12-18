-- Demo/test verisindeki müşteri telefon numaralarını siler (gerçek kişilere denk gelmesin).
-- phpMyAdmin > SQL: önce yerel `demirtas`, canlıya alırken canlı veritabanında BİR KEZ çalıştırılır.
UPDATE cariler SET telefon = NULL;
