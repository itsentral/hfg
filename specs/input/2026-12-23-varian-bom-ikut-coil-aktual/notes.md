# 2026-12-23 — Varian BOM item Laporan Produksi mengikuti coil aktual

Sumber: pesan user (chat), 2026-12-23. Laporan masalah: Submit Laporan Produksi SPK "TEST" ditolak dengan alert
"Product Costing Incomplete" untuk SPANDECK 0.25 ECO X 5 Mtr, padahal Hasil Costing Type 038.1 dan 038.2 sudah lengkap.

Pertanyaan ke user: bila varian di SPK berbeda dengan coil yang benar-benar dipakai, mana yang diikuti? Usulan: ikuti coil
aktual untuk semua item, dengan peringatan bila berbeda dari SPK.

Jawaban user, apa adanya:

> setuju, ikuti coil aktual, lanjut revisi spec dan kodenya

Pemetaan:
- Varian tiap item (KW 1, Stok Bebas, KW 2) = baris BOM produk item itu yang `id_material`-nya sama dengan coil sumber.
- Aturan "dipakai varian SPK yang pertama" (2026-10-26) dicabut: `no_uniq_id` milik produk lain tidak pernah cocok.
- Varian pada SPK tetap ada sebagai rencana; bila berbeda dari coil aktual, sistem memberi peringatan tanpa menolak.

Extracted: FR-48, FR-74 -> `docs/fr-nfr.md`; catatan ERD -> `docs/diagrams/erd-revisi.drawio`; istilah -> `context/index/vocabulary.md`.
