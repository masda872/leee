CREATE TABLE shop_role (code VARCHAR(16) PRIMARY KEY) ENGINE=InnoDB;
INSERT INTO shop_role VALUES ('customer'),('admin');
ALTER TABLE member MODIFY role VARCHAR(16) NOT NULL DEFAULT 'customer',
    ADD FOREIGN KEY (role) REFERENCES shop_role(code);
ALTER TABLE perfume ADD FOREIGN KEY (brand) REFERENCES shop_brand(name) ON UPDATE CASCADE;
CREATE TABLE perfume_category (
    perfume_id INT NOT NULL,
    category_code VARCHAR(60) NOT NULL,
    PRIMARY KEY (perfume_id,category_code),
    FOREIGN KEY (perfume_id) REFERENCES perfume(id),
    FOREIGN KEY (category_code) REFERENCES shop_category(code)
) ENGINE=InnoDB;
INSERT INTO perfume_category
SELECT DISTINCT e.perfume_id, c.code FROM catalog_entry e
JOIN JSON_TABLE(e.categories,'$[*]' COLUMNS (code VARCHAR(60) PATH '$')) j
JOIN shop_category c ON c.code=j.code;
CREATE TABLE shop_note (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(500) NOT NULL UNIQUE
) ENGINE=InnoDB;
CREATE TABLE perfume_note (
    perfume_id INT NOT NULL,
    tier TINYINT UNSIGNED NOT NULL CHECK (tier BETWEEN 0 AND 2),
    position INT UNSIGNED NOT NULL,
    note_id INT NOT NULL,
    PRIMARY KEY (perfume_id,tier,position),
    FOREIGN KEY (perfume_id) REFERENCES perfume(id),
    FOREIGN KEY (note_id) REFERENCES shop_note(id)
) ENGINE=InnoDB;
CREATE TEMPORARY TABLE note_seed AS
SELECT p.id AS perfume_id, t.tier, j.pos, j.name
FROM perfume p
CROSS JOIN (SELECT 0 AS tier,'Верхние ноты' AS label UNION ALL SELECT 1,'Ноты сердца' UNION ALL SELECT 2,'Базовые ноты') t
JOIN JSON_TABLE(JSON_EXTRACT(p.pyramid,CONCAT('$."',t.label,'"')),'$[*]' COLUMNS (pos FOR ORDINALITY, name VARCHAR(500) PATH '$')) j
WHERE j.name <> '';
INSERT INTO shop_note(name) SELECT DISTINCT name FROM note_seed;
INSERT INTO perfume_note SELECT s.perfume_id,s.tier,s.pos,n.id FROM note_seed s JOIN shop_note n ON n.name=s.name;
DROP TEMPORARY TABLE note_seed;
CREATE TABLE shopping_cart (
    member_id INT PRIMARY KEY,
    FOREIGN KEY (member_id) REFERENCES member(id)
) ENGINE=InnoDB;
INSERT INTO shopping_cart SELECT DISTINCT member_id FROM cart_line;
ALTER TABLE cart_line ADD FOREIGN KEY (member_id) REFERENCES shopping_cart(member_id);
