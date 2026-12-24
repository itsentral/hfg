-- Jalankan pada database HFG tujuan. Menu mengikuti induk modul yang sudah terpasang.
-- Hak View, Add, dan Manage tersedia untuk ditetapkan melalui User Management.
START TRANSACTION;

INSERT INTO menus (title, link, icon, target, group_menu, parent_id, permission_id, status, `order`, pusat, created_on)
SELECT registration.title, registration.route, registration.icon, sibling.target, sibling.group_menu,
       sibling.parent_id, 0, 1, COALESCE(sibling.`order`, 0) + registration.position_offset,
       sibling.pusat, NOW()
FROM (
    SELECT 'Asset Ownership' AS title, 'asset_reference/ownership' AS route, 'fa fa-angle-right' AS icon,
           'asset_category' AS sibling_link, 1 AS position_offset
    UNION ALL SELECT 'Asset Tax Category', 'asset_reference/tax_category', 'fa fa-angle-right',
                     'asset_category', 2
    UNION ALL SELECT 'Cost Center', 'asset_reference/cost_center', 'fa fa-angle-right',
                     'department', 1
) registration
JOIN menus sibling ON sibling.id = (
    SELECT MIN(existing.id) FROM menus existing
    WHERE existing.link = registration.sibling_link AND existing.parent_id > 0
)
WHERE NOT EXISTS (SELECT 1 FROM menus existing WHERE existing.link = registration.route);

INSERT INTO permissions (nm_permission, id_menu, nm_menu, ket, created_on)
SELECT CONCAT(registration.prefix, '.', operation.name), menu.id, menu.title, operation.name, NOW()
FROM (
    SELECT 'Asset_Ownership' AS prefix, 'asset_reference/ownership' AS route
    UNION ALL SELECT 'Asset_Tax_Category', 'asset_reference/tax_category'
    UNION ALL SELECT 'Asset_Cost_Center', 'asset_reference/cost_center'
) registration
JOIN menus menu ON menu.id = (
    SELECT MIN(existing.id) FROM menus existing WHERE existing.link = registration.route
)
CROSS JOIN (SELECT 'View' AS name UNION ALL SELECT 'Add' UNION ALL SELECT 'Manage') operation
WHERE NOT EXISTS (
    SELECT 1 FROM permissions existing
    WHERE existing.nm_permission = CONCAT(registration.prefix, '.', operation.name)
);

UPDATE menus menu
JOIN permissions permission ON permission.id_menu = menu.id AND permission.nm_permission = CASE menu.link
    WHEN 'asset_reference/ownership' THEN 'Asset_Ownership.View'
    WHEN 'asset_reference/tax_category' THEN 'Asset_Tax_Category.View'
    WHEN 'asset_reference/cost_center' THEN 'Asset_Cost_Center.View'
END
SET menu.permission_id = permission.id_permission
WHERE menu.link IN ('asset_reference/ownership', 'asset_reference/tax_category', 'asset_reference/cost_center');

COMMIT;

SELECT parent.title AS parent_menu, menu.title, menu.link, permission.nm_permission
FROM menus menu
JOIN menus parent ON parent.id = menu.parent_id
JOIN permissions permission ON permission.id_permission = menu.permission_id
WHERE menu.link IN ('asset_reference/ownership', 'asset_reference/tax_category', 'asset_reference/cost_center')
ORDER BY parent.title, menu.`order`;
