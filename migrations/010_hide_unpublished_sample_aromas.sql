-- Keep the three original examples and their variants available for editing.
-- They were never listed in the published storefront.
UPDATE perfume p
LEFT JOIN catalog_entry e ON e.perfume_id=p.id
SET p.active=0
WHERE e.perfume_id IS NULL
  AND ((p.id=1 AND p.name='Ambre du Soir' AND p.brand='Atelier MyScent')
    OR (p.id=2 AND p.name='Fleur de Lin' AND p.brand='Maison Aube')
    OR (p.id=3 AND p.name='Bois de Minuit' AND p.brand='Atelier MyScent'));
