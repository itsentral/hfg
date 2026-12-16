-- Jalankan pada database HFG. Data pemetaan COA yang sudah ada tetap dipakai.
CREATE TABLE IF NOT EXISTS coa_expense (
    id SMALLINT NOT NULL AUTO_INCREMENT,
    jenis_pengeluaran VARCHAR(50) DEFAULT NULL,
    keterangan VARCHAR(255) DEFAULT NULL,
    coa VARCHAR(3500) DEFAULT NULL,
    created_by VARCHAR(50) DEFAULT NULL,
    created_on DATETIME DEFAULT NULL,
    modified_by VARCHAR(50) DEFAULT NULL,
    modified_on DATETIME DEFAULT NULL,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

START TRANSACTION;

-- Cari induk dari judul, karena ID menu dapat berbeda antar database.
SET @coa_expense_parent = (
    SELECT IF(COUNT(*) = 1, MIN(id), NULL)
    FROM menus
    WHERE parent_id = 0 AND group_menu = 1 AND LOWER(TRIM(title)) = 'master data'
);
SET @coa_expense_next_order = (
    SELECT COALESCE(MAX(`order`), 0) + 1 FROM menus WHERE parent_id = @coa_expense_parent
);

INSERT INTO menus (title, link, icon, target, group_menu, parent_id, permission_id, status, `order`)
SELECT 'Master COA', 'coa_expense', 'ti ti-list-details', '_self', 1,
       @coa_expense_parent, 0, 1, @coa_expense_next_order
WHERE @coa_expense_parent IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM menus WHERE group_menu = 1 AND TRIM(BOTH '/' FROM link) = 'coa_expense');

SET @coa_expense_menu = (
    SELECT MIN(id) FROM menus
    WHERE @coa_expense_parent IS NOT NULL AND group_menu = 1 AND TRIM(BOTH '/' FROM link) = 'coa_expense'
);

INSERT INTO permissions (nm_permission, ket, id_menu, nm_menu, created_on, created_by)
SELECT CONCAT('Coa_expense.', a.action_name), a.action_name, @coa_expense_menu, 'Master COA', NOW(), 1
FROM (
    SELECT 'View' AS action_name
    UNION ALL SELECT 'Add'
    UNION ALL SELECT 'Manage'
    UNION ALL SELECT 'Delete'
) AS a
WHERE @coa_expense_menu IS NOT NULL
  AND NOT EXISTS (
      SELECT 1 FROM permissions AS p WHERE p.nm_permission = CONCAT('Coa_expense.', a.action_name)
  );

UPDATE permissions
SET id_menu = @coa_expense_menu, nm_menu = 'Master COA'
WHERE @coa_expense_menu IS NOT NULL
  AND nm_permission IN ('Coa_expense.View', 'Coa_expense.Add', 'Coa_expense.Manage', 'Coa_expense.Delete');

SET @coa_expense_view = (
    SELECT MIN(id_permission) FROM permissions
    WHERE id_menu = @coa_expense_menu AND nm_permission = 'Coa_expense.View'
);

UPDATE menus
SET title = 'Master COA', link = 'coa_expense', status = 1, permission_id = @coa_expense_view,
    `order` = IF(parent_id = @coa_expense_parent, COALESCE(`order`, @coa_expense_next_order), @coa_expense_next_order),
    parent_id = @coa_expense_parent
WHERE id = @coa_expense_menu AND @coa_expense_view IS NOT NULL;

-- Auth memperlakukan anggota user_groups dengan id_group 1 sebagai Administrator.
-- Simpan grant eksplisit bila grup Administrator terdaftar di tabel groups.
INSERT INTO group_permissions (id_group, id_permission)
SELECT g.id_group, p.id_permission
FROM `groups` AS g
CROSS JOIN (
    SELECT MIN(id_permission) AS id_permission
    FROM permissions
    WHERE id_menu = @coa_expense_menu
      AND nm_permission IN ('Coa_expense.View', 'Coa_expense.Add', 'Coa_expense.Manage', 'Coa_expense.Delete')
    GROUP BY nm_permission
) AS p
WHERE g.id_group = 1
  AND NOT EXISTS (
      SELECT 1 FROM group_permissions AS gp
      WHERE gp.id_group = g.id_group AND gp.id_permission = p.id_permission
  );

COMMIT;

SELECT CASE WHEN @coa_expense_parent IS NULL
    THEN 'Master Data induk tidak ditemukan atau lebih dari satu. Menu tidak didaftarkan.'
    ELSE 'Master COA terdaftar di bawah Master Data.'
END AS hasil;

SELECT m.title, m.link, parent.title AS parent_title, p.nm_permission,
       EXISTS (SELECT 1 FROM group_permissions gp WHERE gp.id_group = 1 AND gp.id_permission = p.id_permission)
       AS administrator_group_grant
FROM menus m
JOIN menus parent ON parent.id = m.parent_id
JOIN permissions p ON p.id_menu = m.id
WHERE m.id = @coa_expense_menu
ORDER BY p.id_permission;
