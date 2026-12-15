-- Jalankan pada database aplikasi HFG yang dipilih di server.
-- Grup 1 adalah Administrator menurut Auth HFG.
START TRANSACTION;

SET @accounting_menu_order = (
    SELECT COALESCE(MAX(m.order), 0) + 1
    FROM menus AS m WHERE m.parent_id = 0 AND m.group_menu = 1
);

INSERT INTO menus (title, link, icon, target, group_menu, parent_id, permission_id, status, `order`)
SELECT 'Accounting', 'accounting', 'ti ti-calculator', '_self', 1, 0, 0, 1, @accounting_menu_order
WHERE NOT EXISTS (
    SELECT 1 FROM menus WHERE parent_id = 0 AND TRIM(BOTH '/' FROM link) = 'accounting'
);

SET @accounting_menu_id = (
    SELECT MIN(id) FROM menus WHERE parent_id = 0 AND TRIM(BOTH '/' FROM link) = 'accounting'
);

INSERT INTO permissions (nm_permission, ket, id_menu, nm_menu, created_on, created_by)
SELECT CONCAT('Accounting.', a.action_name), a.action_name, @accounting_menu_id, 'Accounting', NOW(), 1
FROM (
    SELECT 'View' AS action_name
    UNION ALL SELECT 'Add'
    UNION ALL SELECT 'Manage'
    UNION ALL SELECT 'Delete'
) AS a
WHERE @accounting_menu_id IS NOT NULL
  AND NOT EXISTS (
      SELECT 1 FROM permissions AS p WHERE p.nm_permission = CONCAT('Accounting.', a.action_name)
  );

UPDATE permissions
SET id_menu = @accounting_menu_id, nm_menu = 'Accounting'
WHERE @accounting_menu_id IS NOT NULL
  AND nm_permission IN ('Accounting.View', 'Accounting.Add', 'Accounting.Manage', 'Accounting.Delete');

SET @accounting_view_id = (
    SELECT MIN(id_permission) FROM permissions
    WHERE id_menu = @accounting_menu_id AND nm_permission = 'Accounting.View'
);

UPDATE menus
SET title = 'Accounting', link = 'accounting', icon = 'ti ti-calculator',
    target = '_self', group_menu = 1, permission_id = @accounting_view_id, status = 1
WHERE id = @accounting_menu_id AND @accounting_view_id IS NOT NULL;

INSERT INTO group_permissions (id_group, id_permission)
SELECT g.id_group, p.id_permission
FROM `groups` AS g
CROSS JOIN (
    SELECT MIN(id_permission) AS id_permission
    FROM permissions
    WHERE id_menu = @accounting_menu_id
      AND nm_permission IN ('Accounting.View', 'Accounting.Add', 'Accounting.Manage', 'Accounting.Delete')
    GROUP BY nm_permission
) AS p
WHERE g.id_group = 1
  AND NOT EXISTS (
      SELECT 1 FROM group_permissions AS gp
      WHERE gp.id_group = g.id_group AND gp.id_permission = p.id_permission
  );

COMMIT;

SELECT m.id, m.title, m.link, m.status, p.nm_permission,
       EXISTS (
           SELECT 1 FROM group_permissions AS gp
           WHERE gp.id_group = 1 AND gp.id_permission = p.id_permission
       ) AS administrator_access
FROM menus AS m
JOIN permissions AS p ON p.id_menu = m.id
WHERE m.id = @accounting_menu_id
ORDER BY p.id_permission;
