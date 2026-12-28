# 2026-12-28 — Laporan Produksi: copy baby coil, berat Sisa/Hold otomatis, Stok Bebas lebih dari satu

Sumber: pesan user (chat), 2026-12-28, apa adanya:

> - saat mengisi laporan, untuk di bagian KW 1 Product (from SPK) tambahkan tombol copy baby coil, yang dimana akan menambah baris baru dengan coil yang sama, karena user itu mengisi spk bisa mengisi baby coil lebih dari 1 dengan weight yang berbeda
> - untuk bagian Sisa Coil & Hold Coil untuk field Remaining Weight (kg) buat sistem menghitung otomatis saat user pilih coil dengan rumus Rumus Default : Nett Packing List - (Total Berat KW 1 + Total Berat Stok Bebas + Total Berat KW 2) --> masih bisa edit
> - dan untuk di bagian Free Stock bisa menambah lebih dari 1

Penafsiran implementasi (belum dikonfirmasi user): rumus dihitung per coil yang dipilih; berlaku untuk Sisa Coil dan Hold Coil;
bila satu coil ada di Sisa dan Hold, berat baris lain ikut dikurangkan; hasil negatif menjadi 0; scrap tidak dikurangkan.

Extracted: FR-09, FR-10, FR-12, FR-13 -> `docs/fr-nfr.md`.
