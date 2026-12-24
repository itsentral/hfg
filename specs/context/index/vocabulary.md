# Vocabulary — business language to our names

Hand-maintained, and it has to be: this file covers the gap no scanner can
close — **the words the business uses are not the words in the artifacts.**
Somebody told "the client wants the kartu stok screen changed" has to know which
diagram page, which entity, and later which class that is, and grepping the
business term with a space in it finds none of them.

Read this before searching for anything by its business name. Terms are listed
in **the client's language first**, because that is what tickets, elicitation
notes and users actually say — see the domain-language rule in
`context/general-rules.md`.

## Traps — where the obvious guess is wrong

The highest-value section. Fill it with the terms that have already caused a
wrong search, not with everything.

| You hear | It is | Not |
|---|---|---|
| _{business term}_ | _{the artifact and/or code name, with the file it lives in}_ | _{the plausible guess that returns nothing}_ |
| _Costbook Material_ | the **average value per material, per source warehouse** (Gudang Produksi 2 / WIP / Hold — each its own number), read by UC-11's HPP/jurnal inputs; see `docs/fr-nfr.md` "Konfirmasi klien" | _Product Costing_ — that is a **separate module**'s (in scope since 2026-10-07, `docs/fr-nfr.md` FR-37–FR-58) standard rate per product (Man Power, FOH, etc.), read by production as a dependency, never the same number as Costbook Material even when a source sheet's row literally says "Costbook Material dari Gudang Produksi 2" for a Hold/WIP-sourced coil (that literal wording is wrong per client confirmation — the rule is "gudang asal", not always Produksi 2) |
| _Gudang Material Hold_ | (client edit, 2026-09-21, unresolved) most likely a **status flag on Gudang Produksi 2 stock**, not a separate physical warehouse — `docs/workbook.xlsx` Entities sheet now carries its `Modul` as the literal string `Gudang Produksi 2 "Status HOLD"` rather than a real module, and `context/index/map.md`'s Entities section flags this as open | a **third warehouse alongside Gudang Produksi 2 and Gudang WIP** — that was the pre-edit assumption (`UC-N01`'s "Add Coil from Hold" source), now superseded pending client confirmation |
| _Claim Material_ | the **Purchasing** process in `docs/fr-nfr.md` FR-75–FR-94 (UC-N21..N35, `claim_material` and its 8 siblings in `erd-revisi.drawio` page 1, mockup `ui-mockup/claim-*.html`); it processes **Hold Coil, KW 2 (Supplier), Reject (Supplier)** from the production report (OQ-C1, confirmed 2026-10-27) | _FR-06 as first written ("Claim Material (PPIC)")_ — superseded; PPIC only owns the Retur leg (SPK Re-Pack, Surat Jalan Retur) |
| _Material On Hold_ | a **tab** on the existing Stok Gudang Coil screen (UC-N35, PG-27), not a warehouse and not a table; it reads `claim_material` where `asal` = Hold Coil | `gudang_material_hold` (the Hold warehouse entity of the production report, FR-08) — a different thing |
| _Kompensasi_ / _Retur_ | the two **jalur** on `claim_material_decision.jalur`; one coil may take both (FR-78); Kompensasi → Debit Note (credits Biaya KW 2 Supplier or Biaya Scrap by `claim_material.asal`, OQ-C3), Retur → SPK Re-Pack → Surat Jalan Retur | one status per coil |
| _Debit Note_ (claim) | `debit_note` (`jalur` Kompensasi/Retur); **only Kompensasi journals when issued**, the Retur journal is posted at Confirm Surat Jalan (FR-86); its currency FK is `id_kurs` because the real `mata_uang` PK is `id_kurs` | a Debit Note that journals on every issue; `id_mata_uang` |
| _Alokasi Debit Note_ | extra lines on the **existing** payment flow (`request_payment` → `payment_approve`): chosen at Request Payment, negative `payment_approve_details` line at payment, trace in `alokasi_debit_note` (FR-88, OQ-C8) | a separate payment document |
| _Subkont_ / _SPK Subkont_ | the **PPIC** process of sending Material (slitting, unit **Pack**) or Finish Good (tambah pasir, unit **pcs**) to a vendor: `tr_spk_subkont_header/detail`, `docs/fr-nfr.md` FR-99–FR-125, UC-17–UC-27, `erd-revisi.drawio` page 3 "Subkont ERD"; it extends `production_planning` + `delivery_fg`, has **no vendor and no PO** on the SPK | `tr_spk_material_header` (that is SPK Produksi) or a purchase order |
| _Tampungan Siap Kirim_ | a **logical staging area** (physical separation only, account stays Inventory) = `tr_subkont_tampungan`; it is not a warehouse in `warehouse_stock` and has no journal | a new COA / `gudang_*` table |
| _Material In Supplier_ | the **clearing account** debited when a Surat Jalan Subkont is confirmed and credited at incoming (FR-109/FR-122); the per-vendor balance is the ledger `subkont_in_supplier_ledger` | `Material On Hold` or `in_transit` of Retur |
| _LHP_ (Laporan Subkont) | the vendor's report entered in the **Portal Vendor** = `tr_laporan_subkont` (+ `_detail`, `_baby`, `_fg`, `_revisi`); the vendor never sees costbook or value (NFR-18) | `production_reports` (Laporan Produksi) |
| _Unbill (Jasa Subkont)_ | credit at incoming for the service cost (Total Weight Slitting × Price/Kg jasa) until the vendor invoice arrives; settled by the PO Jasa (not per Kg, a service may be "1 lot"; OQ-S10 answered); account code is a placeholder until the BA sets it (OQ-S9, accepted) | a table or a PO line |

Four trap shapes worth watching for, all of which produce a confident wrong
answer rather than an empty result:

- **The name was translated once and not again.** The entity is `Regulation`,
  the table is `regulasi`, and no class is called `Regulasi`.
- **The singular and the plural are different concepts.** One is the type, the
  other is the physical instance, and both exist.
- **One word means three things.** The same term names a model, a screen, and a
  schedule, and only context distinguishes them.
- **It is not an entity at all.** The word everyone says is a column on
  something else, or a derived view, and searching for a table by that name
  finds nothing because there is nothing to find.

## By area

Group by the same areas the workbook's Modules sheet uses, so the vocabulary,
the ERD, and the class diagram cannot disagree about what a module is.

### Manufacturing/Production

- **Baby Coil** — the individual roll-level unit inside a **Pack** (`No. Uniq Pack`); a Pack
  contains a `Jumlah Baby Coil dalam Pack` count of these. Don't conflate the two: `docs/workbook.xlsx`
  Entities sheet lists both as separate entities (UC-01), and every downstream UC (Add Coil,
  FG KW1/KW2, Sisa Coil, Hold Coil) selects a **Baby Coil**, never a Pack.
- **KW1 / KW2 / Stok Bebas** — three different Finish Good outcomes of the same production
  session, each its own UC: KW1 (`UC-04`, first-quality product against the running SPK), KW2
  (`UC-05`, second-quality/reject-grade product, split Internal vs. Supplier), Stok Bebas
  (`UC-N02`, product made from leftover coil **outside** the running SPK — not a KW grade at
  all). "KW2" is not a defect flag on KW1's row; it is a fully separate input flow.
- **Sisa Coil vs. Hold Coil** — both are "leftover" but not the same: Sisa Coil (`UC-N03`) is
  the remaining weight of a baby coil after normal production, feeds Stok Gudang WIP for reuse
  next session; Hold Coil (`UC-N04`) is coil set aside pending Claim/inspection and **blocks**
  Submit Laporan Produksi (`UC-10`) until resolved (FR-17/NFR-06) — Sisa Coil never blocks Save.

### Product Costing

Sumber: sheet *Istilah* di `input/Rev.1 Use Case Product Costing.xlsx` (2026-10-19). Kolom
"Catatan" menyebut keputusan user atau nama ERD; arti sudah disesuaikan dengan
`docs/fr-nfr.md` "Revisi Rev.1" bila ada perbedaan dari sheet.

| Istilah | Artinya | Catatan |
|---|---|---|
| BOM (Bill of Materials) | Daftar bahan beserta jumlahnya yang dibutuhkan untuk membuat satu produk. | ERD `BOM Header` / `BOM Detail`; satu produk punya banyak BOM, tidak boleh memakai material yang sama dua kali (FR-51). |
| Varian Tebal | Jenis produk yang dibedakan berdasarkan ketebalannya. | Kolom `Varian type` pada BOM Header (keputusan user 2026-10-19). |
| Berat/Meter | Berat produk untuk setiap satu meter. | **Dihitung di BOM**: `((Tebal − Toleransi) × Lebar Coil × Berat Jenis) + Coating` (FR-51); bukan lagi atribut Master Material. |
| Flow Process & Cycle Time | Urutan proses produksi dan lama pengerjaan tiap proses. | ERD `Flow Process Header/Detail`; dikunci per Product Category (L2). |
| Man Hour | Jam kerja tenaga kerja yang dibutuhkan untuk membuat produk. | Total Man Hour per Kategori Produk; Rate Man Hour = Rate Man Power; Man Power Cost = Total Man Hour × Rate Man Power. |
| FOH (Factory Overhead) | Biaya pabrik yang tidak langsung ke produk, misalnya listrik dan perawatan mesin. | Rate per Kategori Produk dalam **Rp/Kg**; Rp/Meter = Rate × Berat/Meter (user 2026-10-19). |
| Bahan Pendukung Khusus | Bahan tambahan di luar bahan baku utama yang dibutuhkan untuk kategori produk tertentu. | Rate Rp/Kg per Kategori Produk; termasuk Biaya Proses (bukan Manufacturing Support). |
| Faktor Indirect Labor | Pengali biaya tenaga kerja tidak langsung pada Man Power Cost. | **Master tersendiri** (global, satu nilai), dikelola Costing, karena dapat berubah; bukan per Product Category dan hanya pengali di Man Power Cost (user 2026-10-20); mengalikan (Total Man Hour × Rate 1/3 Operator + Borongan Rp/Meter). |
| Consumable (Umum) | Bahan habis pakai yang dipakai secara umum di produksi. | Rate Rp/Kg, berlaku semua produk; termasuk Manufacturing Support. |
| Scrap | Sisa atau buangan bahan produksi. Di alur ini dihitung sebagai persen dari Material Cost. | Rate Scrap (%); beda dari `production_report_scraps` (scrap aktual). |
| Biaya Koordinasi | Biaya untuk mengoordinasikan produksi. Di alur ini dihitung memakai Berat/Meter. | Rate Rp/Kg × Berat/Meter; kolom ERD `coordinator_cost_*`. |
| Manufacturing Support | Gabungan biaya penunjang produksi: Consumable, Scrap, dan Biaya Koordinasi. | Bukan Biaya Proses (UC-13 langkah 4 salah ketik, user 2026-10-19). |
| Kurs | Nilai tukar USD ke Rupiah. | ERD `Master Kurs`. |
| Price Reference Rp/Kg | Harga acuan material dalam Rupiah per Kg, dihitung dari harga USD/Kg dan kurs. | USD/Kg = **Max** History Pembelian (hanya Max dipakai, user 2026-10-19). |
| Material Cost | Biaya bahan baku untuk membuat satu produk. | Rp/Kg = Price Reference; Rp/Meter = Price Reference × Berat/Meter. |
| HPP (Harga Pokok Produksi) | Total biaya membuat produk: Material Cost + Biaya Proses + Manufacturing Support. | Jangan tertukar dengan `total_hpp_*` di Laporan Produksi (HPP aktual dengan Costbook Material). |
| Other Cost | Biaya di luar produksi yang ikut dihitung. | **Enam elemen terbaru (UC-09):** Sales & Marketing, Transport, Finance & Admin, Management Fee, Interest, Profit. Daftar empat elemen di sheet *Istilah* usang. Masing-masing % × HPP. |
| Bottom Price | Harga batas bawah, yaitu HPP ditambah Other Cost. | `HPP + Σ (Rate Other Cost × HPP)` (user 2026-10-19). |
| Negotiation Allowance (Extra Margin) | Tambahan margin sebagai ruang untuk negosiasi harga dengan pelanggan. | **Persentase per Product Category** × Bottom Price; Price List = Bottom Price + allowance. Rate aktif hanya berubah setelah pengajuan Sales Manager **disetujui GM** (FR-67, BPMN Sales D01, user 2026-10-21). |
| Extra Margin | Nama lain **Negotiation Allowance** di BPMN Sales D01 ("Update dan Ajukan Rate Extra Margin baru", gateway "Approval Extra Margin"). | Perubahan rate diajukan **Sales Manager**, diputuskan **GM** (Approved / Reject); Reject kembali ke Sales Manager. Berbeda dari **diskon Quotation** (<5% Sales, 5–10% Sales Manager, >10% GM) yang di luar scope Product Costing. |
| Notifikasi Perubahan Bottom Price | Peringatan di dashboard ke Sales bahwa Bottom Price suatu Produk × varian BOM berubah karena costing baru, supaya Sales Manager menilai apakah Rate Extra Margin lama masih sesuai harga pasar dan memutuskan **Ajukan Rate Extra Margin Baru** atau **Tidak Perlu Diubah**. | Usulan (FR-68–FR-70, UC-N18, entitas ERD `bottom_price_notification`); rincian diasumsikan, open question 25–32. Sistem tidak mengubah rate/Pricelist otomatis (NFR-16). |
| Update Costing | Aksi (tombol di Simulasi Costing) yang menetapkan hasil costing terbaru. | **Pemicu utama** History Costing dan Notifikasi Perubahan Bottom Price (user 2026-10-21, OQ 43 dan 48); simulasi di layar tetap live, tetapi riwayat dan notifikasi baru dibuat saat Update Costing dijalankan. |
| History Costing | Riwayat (hanya baca) perubahan costing: tiap kali costing diperbarui dan Bottom Price atau komponen suatu Produk × varian BOM berubah, disimpan waktu, pengguna, sumber perubahan, Bottom Price lama dan baru, dan snapshot komponen. | Diusulkan (FR-71, NFR-17); dikonfirmasi 2026-10-21: perubahan Extra Margin yang disetujui GM dan Draft Pricelist tidak dicatat; masa simpan 1 tahun lalu backup data; dilihat pengguna dengan hak akses; ekspor Excel; lewat Activity Log (`write_log`).; pemicu utama = aksi Update Costing di Simulasi (user 2026-10-21); ekspor Excel perlu hak Manage dan tanpa backup |
| History Price List | Riwayat (hanya baca) Pricelist yang sudah Disetujui per Produk × varian BOM, dengan Price List lama dan baru. | Diusulkan (FR-72, NFR-17); dikonfirmasi 2026-10-21: hanya saat Disetujui (Draft, Diajukan, Ditolak, Dihitung Ulang, dan Extra Margin tidak dicatat); masa simpan 1 tahun lalu backup data; hak akses; ekspor Excel; lewat Activity Log. Daftar Pricelist dan Product Catalog menampilkan nama produk di depan (FR-73).; rilis ke Product Catalog tidak dicatat; ekspor Excel perlu hak Manage dan tanpa backup (user 2026-10-21) |
| Harga jual saat ini | Harga jual yang sedang berlaku sebagai pembanding pada notifikasi Bottom Price. | Diasumsikan = Price List pada Product Catalog terakhir dirilis; bila belum ada, Price List baseline (OQ 27). |
| Price List / Pricelist | Daftar harga jual produk. Di alur ini dihitung dari Bottom Price dan Negotiation Allowance. | Harus disetujui Management sebelum menjadi Product Catalog. |
| Product Catalog | Katalog produk berisi harga resmi yang sudah disetujui Management. | Dirilis Sales setelah Approve (UC-18); **disimpan sebagai data** (snapshot harga yang disetujui, user 2026-10-19). |

Istilah yang **tidak ada di sheet *Istilah*** tetapi dipakai di Use Case/BPMN: **Rate Man Power**
(= Rate Man Hour di BPMN, per Product Category) = `(Rate 1/3 Operator + Rate Borongan Helper)
× Faktor Indirect Labor` (per meter: `(Total Man Hour × Rate 1/3 Operator + Borongan Rp/Meter) × Faktor`, FR-56); **Rate 1/3 Operator** = (Rate Direct
Labor Operator ÷ 173 jam) × 1/3 (dibulatkan ke atas ke Rupiah penuh sesudah dikali 1/3), karena Operator dianggap hanya 1/3 bekerja langsung pada produk;
**Rate Borongan Helper** dari master Borongan per Product Category, hanya dalam **Rp/Meter** (tanpa Rp/Pcs dan tanpa konversi, user 2026-10-20);
**Master Standard Material** (Standar Toleransi, Berat Jenis, Coating; UC-03; global, satuan tidak
ditampilkan).

**Varian BOM pada SPK** (FR-74; OQ 50, 51, 53, 54, 55 dijawab 2026-10-26: SPK ditolak bila produk tanpa varian BOM atau Hasil Costing belum lengkap, varian per produk, terkunci setelah laporan produksi diinput): varian BOM (No. Uniq ID, mis. Type 001.1) yang dipilih saat Add SPK setelah memilih produk;
dasar Rp/Kg Hasil Costing untuk HPP (FR-48), disimpan di kolom `no_uniq_id` pada `tr_spk_material_detail` dan `production_report_items` (label tampilan: Varian BOM (no_uniq_id); "No. Uniq ID" = istilah bisnis untuk nilainya, mis. Type 001.1; direvisi 2026-10-26 dari `varian_type`). **Satu varian = satu baris material pada BOM produk** (`ms_bom_detail`); produk dengan beberapa material berbeda ketebalan punya beberapa varian; kunci = pasangan `id_produk` + `no_uniq_id`; `ms_bom_header.varian_type`/`is_default` hanya kompatibilitas. Pada Laporan Produksi, varian semua item (KW 1, Stok Bebas, KW 2) mengikuti material coil aktual pada BOM produk item itu; varian SPK hanya rencana dan memicu peringatan bila berbeda (FR-48, FR-74, direvisi 2026-12-23).

_Add a term the first time someone has to ask what it maps to._
