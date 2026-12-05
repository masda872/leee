CREATE TABLE perfume (
 id INT PRIMARY KEY AUTO_INCREMENT, name VARCHAR(120) NOT NULL, brand VARCHAR(100) NOT NULL,
 family VARCHAR(80) NOT NULL, notes VARCHAR(255) NOT NULL, image VARCHAR(100) NOT NULL
) ENGINE=InnoDB;
CREATE TABLE variant (
 id INT PRIMARY KEY AUTO_INCREMENT, perfume_id INT NOT NULL, ml INT NOT NULL,
 price INT UNSIGNED NOT NULL, stock INT UNSIGNED NOT NULL,
 FOREIGN KEY(perfume_id) REFERENCES perfume(id), UNIQUE(perfume_id,ml)
) ENGINE=InnoDB;
INSERT INTO perfume(name,brand,family,notes,image) VALUES
('Ambre du Soir','Atelier MyScent','Амбровые','Бергамот · Лабданум · Амбра','amber.jpg'),
('Fleur de Lin','Maison Aube','Цветочные','Нероли · Ирис · Белый мускус','floral.jpg'),
('Bois de Minuit','Atelier MyScent','Древесные','Кардамон · Кедр · Ветивер','perfume.jpg');
INSERT INTO variant(perfume_id,ml,price,stock) VALUES (1,30,3900,8),(1,50,5900,4),(2,30,3400,5),(2,50,4900,0),(3,30,4100,6),(3,50,6100,2);
