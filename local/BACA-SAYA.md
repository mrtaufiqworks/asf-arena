# Ujian tempatan ASF ARENA (komputer anda sendiri)

Ini menjalankan ASF ARENA **di komputer anda** dengan **data rekaan** (32 pasukan, ~384 pemain, 48 perlawanan dijadualkan hari ini). Tiada MySQL, Google atau hosting diperlukan — ia menggunakan SQLite dan simpanan tempatan yang disulitkan dalam folder `local-data`.

## 1. Pasang PHP (sekali sahaja, Windows)
1. Muat turun **PHP 8.3 (atau 8.1+) — VS16 x64 Non Thread Safe, Zip** dari <https://windows.php.net/download/>.
2. Ekstrak ke `C:\php`.
3. Dalam `C:\php`, salin `php.ini-development` → namakan semula kepada `php.ini`. Buka dengan Notepad dan buang tanda `;` di depan baris ini:
   ```
   extension_dir = "ext"
   extension=curl
   extension=fileinfo
   extension=gd
   extension=mbstring
   extension=openssl
   extension=pdo_sqlite
   extension=sodium
   extension=zip
   ```
4. Tambah `C:\php` ke **PATH**: Start → "Edit the system environment variables" → Environment Variables → *Path* → New → `C:\php` → OK.
5. Buka Command Prompt baharu dan taip `php -v` — mesti menunjukkan versi 8.1 atau lebih baharu.

(macOS: `brew install php` · Ubuntu: `sudo apt install php-cli php-sqlite3 php-gd php-mbstring php-curl php-zip`)

## 2. Mula
1. Ekstrak `ASF_ARENA_COMPLETE_SYSTEM.zip` (contoh: `D:\ASF2027\ASF_ARENA`).
2. Klik dua kali **`local\mula-demo.bat`** (paling mudah — tiada apa perlu ditaip; kata laluan demo Kapten & Marshal: `Ujian-Tempatan-2027`) atau **`local\start-local.bat`** (macOS/Linux: `./local/start-local.sh`).
3. Kali pertama: tunggu 30–90 saat, kemudian **taip satu kata laluan** (min 12 aksara) untuk akaun demo Kapten dan Marshal.
4. Pelayar dibuka di <http://127.0.0.1:8080>. Biarkan tetingkap hitam terbuka — menutupnya menghentikan sistem.
5. Maklumat log masuk dipaparkan dan disimpan dalam `local-data\LOGIN-INFO.txt`.

## 3. Akaun
| Peranan | Cara masuk |
|---|---|
| Super Admin | Buka pautan sekali-guna dalam LOGIN-INFO.txt (sah 30 minit) → tetapkan kata laluan → log masuk `superadmin@local.test` → imbas kod QR MFA dengan Google/Microsoft Authenticator di telefon |
| Kapten demo | E-mel dalam LOGIN-INFO.txt + kata laluan yang anda taip (pasukan sudah diluluskan, skuad 12 pemain dikunci) |
| Marshal demo | E-mel dalam LOGIN-INFO.txt + kata laluan yang anda taip (boleh kendali semua perlawanan) |
| Awam | Tidak perlu log masuk |

E-mel sistem (pengesahan, jemputan, kod sijil) tidak dihantar; ia disimpan sebagai fail `.eml` dalam `local-data\storage\mail` — buka dengan Notepad untuk melihat pautan.

## 4. Cadangan ujian
1. **Awam:** Laman utama, Perlawanan, Kedudukan, Carta, Pasukan, Statistik; tukar BM/EN dan tema gelap.
2. **Marshal:** *Perlawanan saya* → pilih perlawanan → pilih jersi → masukkan kesebelasan utama kedua-dua pasukan → *Pengesahan rakan sepasukan* → Sepak mula → gol, kad, penggantian, jeda, rehat, tamat. Cuba matikan Wi-Fi seketika semasa merekod gol — rekod akan dihantar semula apabila talian pulih.
   * Pemain mesti **daftar masuk** dahulu: *Daftar masuk → Daftar masuk manual* (cari pasukan → Daftar masuk + sebab).
3. **Kapten:** sahkan kesebelasan utama dan keputusan di *Perlawanan*; lihat *Kehadiran*, *Bayaran*, *Laporan*.
4. **Admin:** *Bayaran*, *Pasukan*, *Pemain*, *Pertandingan*, *Laporan* (PDF/Excel/CSV), *Sistem → Kesihatan*, *Log audit*.
5. **Daftar masuk QR (pilihan):** *Direktori → Venue*: tukar latitud/longitud venue kepada lokasi anda sekarang. Kemudian Marshal → *Daftar masuk → Buka sesi* → *Papar QR*. Imbas/klik pautan QR **dalam pelayar komputer yang sama** (lokasi hanya dibenarkan pada `127.0.0.1`/HTTPS) dan masukkan No. MyKad rekaan pemain (lihat butiran pemain sebagai Admin → *Papar maklumat sulit*).

## 5. Lain-lain
* **Mula semula dengan data baharu:** `local\start-local.bat --reset` (atau padam folder `local-data`).
* **Jalankan ujian automatik:** klik dua kali `local\run-tests.bat`. Di Windows, 3 ujian serentak (*ConcurrencyTest*) akan **dilangkau** kerana memerlukan Linux/macOS.
* Port 8080 sudah digunakan? Edit `set PORT=8080` dalam `start-local.bat`.
* **Jangan** masukkan data peribadi sebenar dalam ujian tempatan.
* Ujian tempatan ≠ hosting sebenar: untuk Namecheap ikut `docs\DEPLOYMENT_NAMECHEAP.md`.
