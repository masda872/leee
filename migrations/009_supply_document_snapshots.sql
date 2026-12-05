ALTER TABLE supply_line
    ADD COLUMN document_title VARCHAR(460) NULL,
    ADD COLUMN document_sku VARCHAR(40) NULL;

-- For already received supplies, preserve the labels available at migration time.
UPDATE supply_line l
JOIN supply d ON d.id=l.supply_id
JOIN catalog_offer o ON o.id=l.offer_id
JOIN perfume p ON p.id=o.perfume_id
SET l.document_title=CONCAT(p.brand,' · ',p.name,' · ',o.label),
    l.document_sku=o.sku
WHERE d.received_at IS NOT NULL;
