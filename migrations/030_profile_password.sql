-- Fitur Profile, ganti password, dan reset password. Aman dijalankan ulang; data transaksi tidak disentuh.
-- users.login_name          : username untuk login (boleh diganti). users.username tetap kunci data lama, tidak pernah diubah.
-- users.password_changed_at : kosong = password bawaan/hasil reset, wajib diganti saat login berikutnya.
-- Bila ada username ganda, langkah index unik akan gagal. Rapikan dulu akunnya, lalu jalankan ulang file ini.
SET @db := DATABASE();

SET @q := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='users' AND COLUMN_NAME='login_name')=0,
 'ALTER TABLE users ADD COLUMN login_name VARCHAR(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL AFTER username', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

SET @q := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='users' AND COLUMN_NAME='password_changed_at')=0,
 'ALTER TABLE users ADD COLUMN password_changed_at DATETIME NULL AFTER password', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

UPDATE users SET login_name = username WHERE login_name IS NULL;

SET @q := IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=@db AND TABLE_NAME='users' AND INDEX_NAME='uq_users_login_name')=0,
 'ALTER TABLE users ADD UNIQUE KEY uq_users_login_name (login_name)', 'SELECT 1');
PREPARE s FROM @q; EXECUTE s; DEALLOCATE PREPARE s;

CREATE TABLE IF NOT EXISTS user_password_history (
  id INT NOT NULL AUTO_INCREMENT,
  id_user INT NOT NULL,
  password VARCHAR(100) NOT NULL,
  created_on DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_user_password_history_user (id_user, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

SELECT 'jumlah user' AS cek, COUNT(*) AS hasil FROM users
UNION ALL SELECT 'login_name kosong (harus 0)', COUNT(*) FROM users WHERE login_name IS NULL
UNION ALL SELECT 'wajib ganti password', COUNT(*) FROM users WHERE password_changed_at IS NULL AND deleted=0 AND st_aktif=1 AND username<>'admin';
