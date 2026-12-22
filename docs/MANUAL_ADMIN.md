# Manual Admin — ASF ARENA

Panduan ringkas untuk **Super Admin** dan **Admin**. Semua masa dipaparkan dalam waktu Malaysia (MYT). Tindakan penting memerlukan **sebab** dan direkodkan dalam log audit.

## 1. Log masuk & keselamatan
1. Log masuk di `/login` dengan e-mel dan kata laluan.
2. Admin **wajib** mengaktifkan MFA (aplikasi pengesah seperti Google Authenticator). Simpan **kod pemulihan** di tempat selamat.
3. Tindakan sensitif (contoh: tukar kebenaran pengguna, lihat dokumen sulit, padam data, set semula data Ujian) meminta anda **mengesahkan identiti semula**.
4. *Akaun saya → Sesi log masuk*: log keluar peranti lain jika perlu.

## 2. Sediakan edisi baharu (sekali setahun)
1. *Edisi → Edisi baharu*: pilih tahun; boleh **salin tetapan** daripada edisi lalu (kategori, peraturan, venue sahaja — tiada data peribadi disalin).
2. *Kategori*: contoh ASF06 (lahir 2006) dan ASF07 (lahir 2007); 16 pasukan, 4 kumpulan × 4.
3. *Tempoh pendaftaran*: tetapkan mula/tamat bagi Pendaftaran Pasukan, Pendaftaran Pemain, Pindaan, Pengesahan Skuad Akhir.
4. *Peraturan*: yuran (RM1,800), deposit (RM900), yuran bantahan (RM800), tempoh perlawanan, sepakan penalti, radius daftar masuk dan lain-lain. Setiap perubahan disimpan sebagai **versi baharu** dengan sebab.
5. *Polisi untuk disemak*: semak perkara yang belum disahkan penganjur (contoh: kematian mengejut sepakan penalti, mata Permainan Adil) dan tandakan **telah disemak**.
6. *Direktori*: tambah sekolah (dan nama alternatif/ejaan lain), venue (koordinat latitud/longitud + radius), padang.
7. Klik **Aktifkan edisi**.

## 3. Pendaftaran
| Menu | Tugas |
|---|---|
| *Kapten* | Semak gambar, nama dan sekolah → **Luluskan** atau **Tolak** (dengan sebab). |
| *Bayaran* | Buka bukti bayaran → **Sahkan** (resit PDF dijana automatik) atau **Tolak** dengan sebab. Denda boleh ditambah atau dikecualikan. |
| *Pasukan* | **Luluskan** pasukan (slot diperuntukkan; jika penuh → senarai menunggu). Boleh **daftar manual**, **buka semula tempoh** untuk satu pasukan, tarik diri / batalkan / batalkan kelayakan (bayaran tidak dipulangkan). |
| *Pemain* | Semak setiap pemain: kelayakan dikira automatik (tahun lahir, Alumni/Import, kuota import, sekolah). **Sahkan & luluskan** atau **Tolak (perlu dibetulkan)**. Pemain berstatus *Diproses* sedang disegerakkan ke peti besi — tunggu sehingga selesai. |
| *Pindaan* | Luluskan/tolak permohonan tukar nombor jersi, posisi, maklumat hubungan, tambah/keluarkan pemain selepas skuad dikunci. |
| Skuad | Selepas kapten mengesahkan skuad: **Luluskan & kunci skuad** atau **Kembalikan kepada kapten**. |

Melihat maklumat sulit (No. MyKad, telefon, dokumen) memerlukan kebenaran khas dan pengesahan semula; setiap paparan direkodkan.

## 4. Pertandingan
1. *Pertandingan*: **Cabutan automatik** atau pindah pasukan ke kumpulan secara manual → **Jana perlawanan kumpulan**.
2. *Perlawanan*: **Jadual automatik** (tiada pertindihan pasukan/padang) atau jadual manual; **tetapkan Marshal** bagi setiap perlawanan (boleh lebih daripada seorang).
3. Selepas peringkat kumpulan selesai: semak kedudukan (cabut undi jika perlu) → **Jana kalah mati** (LEGEND tempat 1–2, MASTER tempat 3, AMATEUR tempat 4). Padanan boleh diubah di *Edisi → Struktur kalah mati*.
4. Halaman perlawanan Admin: walkover (selepas 5 minit), kedua-dua tidak hadir, keputusan Admin, muktamadkan keputusan yang dipertikai, **buka semula** keputusan yang telah dimuktamadkan (kedudukan, statistik dan penggantungan dikira semula).

## 5. Disiplin, bantahan, rayuan, insiden
*Disiplin*: senarai kad dan penggantungan (dikira automatik), sekatan tambahan (perlawanan, denda, potongan mata, batal kelayakan), senarai hitam (tempoh tertentu), bantahan (semak bukti; terima → yuran dipulangkan), rayuan (penggantungan kekal sehingga diputuskan), laporan insiden daripada Marshal.

## 6. Anugerah & sijil
*Anugerah*: kira calon (Kasut Emas automatik, Permainan Adil automatik), tetapkan MVP dan Sarung Tangan Emas, selesaikan seri, **terbitkan**. *Sijil*: jana dan terbitkan; pemain memuat turun dengan MyKad + kod e-mel.

## 7. Kandungan & laporan
* *Kandungan*: pengumuman (BM + EN) kepada awam / semua kapten / kategori / pasukan tertentu / Marshal; penaja; teks halaman (Tentang, Peraturan, Soalan Lazim, Hubungi, Privasi, Terma); butiran akaun bank.
* *Laporan*: 21 laporan dalam PDF, Excel dan CSV. Laporan bertanda kunci mengandungi maklumat hubungan — gunakan untuk tujuan rasmi sahaja; setiap muat turun direkodkan.

## 8. Pengguna & kebenaran (Super Admin)
* *Pengguna → Cipta pengguna kakitangan*: Marshal atau Admin menerima pautan jemputan e-mel.
* Kebenaran setiap pengguna boleh **Benarkan** / **Nafikan** melebihi lalai peranan.
* Gantung akaun, log keluar semua sesi, set semula MFA (dengan sebab).

## 9. Sistem
* *Tetapan*: mod penyelenggaraan, hidup/matikan modul (pendaftaran, daftar masuk, skor langsung, bantahan, rayuan, sijil, notifikasi telefon), keselamatan log masuk, tempoh simpanan data, logo/sepanduk/warna, kod QR bayaran, sambungan Google.
* *Kesihatan sistem*: semak semua item hijau sebelum hari perlawanan.
* *Log audit*: cari tindakan; **Sahkan rantaian audit** untuk mengesan pengubahsuaian.
* *Tugas & barisan*: penyegerakan peti besi/Drive, e-mel/notifikasi; **Cuba semula** item gagal.
* *Sandaran*: buat dan muat turun sandaran bersulit; pemulihan dilakukan melalui baris perintah (lihat panduan deployment).
* *Privasi*: proses permohonan akses/pembetulan/pemadaman data pemain.

## 10. Hari perlawanan (D-Day) — senarai semak Admin
- [ ] Kesihatan sistem hijau; cron berjalan (lihat *Tugas*).
- [ ] Semua pasukan bayaran penuh/denda selesai (pasukan tertunggak tidak boleh menghantar kesebelasan utama).
- [ ] Marshal ditetapkan untuk setiap perlawanan; Marshal sudah log masuk pada telefon.
- [ ] Sesi daftar masuk dibuka bagi setiap venue; skrin QR dipaparkan.
- [ ] Borang perlawanan (PDF) dicetak sebagai sandaran jika internet terputus.
