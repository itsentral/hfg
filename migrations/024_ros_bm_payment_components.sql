-- Jalankan satu kali pada database HFG sebelum deploy kode rincian BM.
-- Baris lama dipertahankan. NULL pada ringkasan berarti rincian belum tersedia.
CREATE TABLE IF NOT EXISTS tr_ros_payment_component (
    id_ros_payment BIGINT UNSIGNED NOT NULL,
    component_code VARCHAR(32) NOT NULL,
    nominal DECIMAL(18,2) NOT NULL,
    PRIMARY KEY (id_ros_payment, component_code),
    CONSTRAINT fk_ros_payment_component_payment
        FOREIGN KEY (id_ros_payment) REFERENCES tr_ros_payment (id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE payment_approve_details
    ADD COLUMN id_ros_payment BIGINT UNSIGNED DEFAULT NULL,
    ADD KEY idx_payment_approve_details_ros_payment (id_ros_payment);

ALTER TABLE payment_approve
    ADD COLUMN gl_bm DECIMAL(18,2) DEFAULT NULL,
    ADD COLUMN gl_bm_kite DECIMAL(18,2) DEFAULT NULL,
    ADD COLUMN gl_bmt DECIMAL(18,2) DEFAULT NULL,
    ADD COLUMN gl_cukai DECIMAL(18,2) DEFAULT NULL,
    ADD COLUMN gl_ppn_impor DECIMAL(18,2) DEFAULT NULL,
    ADD COLUMN gl_ppnbm DECIMAL(18,2) DEFAULT NULL,
    ADD COLUMN gl_pph_impor DECIMAL(18,2) DEFAULT NULL;
