-- 023_add_ros_packing_list_file.sql
-- Menyimpan referensi file Excel packing list yang diupload user ke tr_ros_header,
-- agar file di uploads/new_ros/ bisa dilacak dari database.
-- File hash di-generate oleh CI upload library (encrypt_name = TRUE).

ALTER TABLE `tr_ros_header`
  ADD COLUMN `file_original_name_packing_list` VARCHAR(255) NULL DEFAULT NULL
    COMMENT 'Nama asli file Excel packing list dari user',
  ADD COLUMN `file_hash_name_packing_list` VARCHAR(255) NULL DEFAULT NULL
    COMMENT 'Nama file hash tersimpan di uploads/new_ros/';

-- Rollback (jalankan manual jika perlu):
-- ALTER TABLE `tr_ros_header`
--   DROP COLUMN `file_hash_name_packing_list`,
--   DROP COLUMN `file_original_name_packing_list`;
