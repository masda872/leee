CREATE TABLE member_avatar (
 member_id INT PRIMARY KEY,
 image_data MEDIUMBLOB NOT NULL
, FOREIGN KEY (member_id) REFERENCES member(id)) ENGINE=InnoDB;
CREATE TABLE supplier (
 id INT PRIMARY KEY AUTO_INCREMENT,
 name VARCHAR(150) NOT NULL UNIQUE
);
CREATE TABLE supply (
 id INT PRIMARY KEY AUTO_INCREMENT,
 supplier_id INT NOT NULL,
 reference_no VARCHAR(80) NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 received_at DATETIME NULL,
 UNIQUE(supplier_id, reference_no)
, FOREIGN KEY (supplier_id) REFERENCES supplier(id)) ENGINE=InnoDB;
CREATE TABLE supply_line (
 supply_id INT NOT NULL,
 offer_id INT NOT NULL,
 quantity INT NOT NULL CHECK(quantity > 0),
 unit_cost DECIMAL(12,2) NOT NULL CHECK(unit_cost >= 0),
 PRIMARY KEY(supply_id, offer_id)
, FOREIGN KEY (supply_id) REFERENCES supply(id), FOREIGN KEY (offer_id) REFERENCES catalog_offer(id)) ENGINE=InnoDB;
