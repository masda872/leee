CREATE TABLE cart_line (
 member_id INT NOT NULL,
 offer_id INT NOT NULL,
 qty INT NOT NULL CHECK(qty>0),
 PRIMARY KEY(member_id,offer_id)
, FOREIGN KEY (member_id) REFERENCES member(id), FOREIGN KEY (offer_id) REFERENCES catalog_offer(id)) ENGINE=InnoDB;
