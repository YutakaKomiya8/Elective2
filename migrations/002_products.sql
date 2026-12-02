-- Phase 1 — products catalog + seed from Prelim $CATALOG

CREATE TABLE IF NOT EXISTS products (
  id          VARCHAR(40) PRIMARY KEY,
  aisle       VARCHAR(20) NOT NULL,
  name        VARCHAR(120) NOT NULL,
  category    VARCHAR(80),
  price       NUMERIC(12,2) NOT NULL,
  image_url   TEXT,
  active      BOOLEAN NOT NULL DEFAULT TRUE,
  created_at  TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_products_aisle ON products(aisle);

INSERT INTO products (id, aisle, name, category, price, image_url) VALUES
 ('dota2','games','Dota 2','MOBA',1299.00,'https://upload.wikimedia.org/wikipedia/en/3/31/Dota_2_Steam_artwork.jpg'),
 ('tekken8','games','Tekken 8','Fighting',2899.00,'https://encrypted-tbn2.gstatic.com/images?q=tbn:ANd9GcTWivDIPpQYlkvnztT5ua9mlhMd8pkeU6rNP7UPtN06mQZW0l9L'),
 ('eldenring','games','Elden Ring','Action RPG',2499.00,'https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcSNhzMqBnyE8eJebI8qI9fJgV8L-24UeRfDEWGcxhB6QeJbpJ4p'),
 ('palworld','games','Palworld','Adventure',1499.00,'https://encrypted-tbn3.gstatic.com/images?q=tbn:ANd9GcT0AZc3Ls8-JHZupuNST874fMrB_dtcdlxlfU9syzpl7Un2LfPy'),
 ('gowr','games','God of War Ragnarök','Story Action',3199.00,'https://encrypted-tbn3.gstatic.com/images?q=tbn:ANd9GcRYqvGZy040Fx-IvUBKs3HA4mez8oLVyvug5IIyi67KdQJW9f2L'),
 ('cyberpunk2077','games','Cyberpunk 2077','Open World',1999.00,'https://encrypted-tbn3.gstatic.com/images?q=tbn:ANd9GcS1dtbBhNNHqyHAUugdokcqjmfvEZgr46h6oVQsLayl0K880gCw'),
 ('hollowknight','games','Hollow Knight','2D Metroidvania',999.00,'https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcRfGCf98td_1NMhbHiPbwKB9BTpMOsS1uQa2CGlVHL95upC5AsI'),
 ('mhwilds','games','Monster Hunter Wilds','Hunting RPG',3399.00,'https://encrypted-tbn3.gstatic.com/images?q=tbn:ANd9GcSbeDErRIUlAT3zcncaJTlEkqa8xJ39i3411RWdqc-6BX6POSeh'),
 ('sts2','games','Slay the Spire 2','Roguelike Deck-Builder',1199.00,'https://upload.wikimedia.org/wikipedia/en/thumb/7/7b/Slay_the_Spire_II_steam_art.jpg/250px-Slay_the_Spire_II_steam_art.jpg'),
 ('stardew','games','Stardew Valley','Role-playing',2799.00,'https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcTpPzj8lHV6gBO1COq6wzPSIIdrNUe9Oaez1hIE5I3FIinwauBa'),

 ('bible','books','The Holy Bible','Scripture',895.00,'https://images.pexels.com/photos/3822681/pexels-photo-3822681.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'),
 ('atomichabits','books','Atomic Habits','Self-Help',599.00,'https://images.pexels.com/photos/4069090/pexels-photo-4069090.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'),
 ('subconscious','books','The Power of Your Subconscious Mind','Self-Help',450.00,'https://images.pexels.com/photos/27565801/pexels-photo-27565801.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'),
 ('courage','books','The Courage to Be Disliked','Self-Help',520.00,'https://images.pexels.com/photos/29378821/pexels-photo-29378821.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'),
 ('awaken','books','Awaken the Giant Within','Self-Help',650.00,'https://images.pexels.com/photos/19879394/pexels-photo-19879394.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'),
 ('richdad','books','Rich Dad Poor Dad','Finance',480.00,'https://images.pexels.com/photos/1132577/pexels-photo-1132577.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'),
 ('thinkgrow','books','Think and Grow Rich','Self-Help',420.00,'https://images.pexels.com/photos/7431280/pexels-photo-7431280.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'),
 ('7habits','books','The 7 Habits of Highly Effective People','Self-Help',550.00,'https://images.pexels.com/photos/34042183/pexels-photo-34042183.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'),
 ('friends','books','How to Win Friends and Influence People','Self-Help',399.00,'https://images.pexels.com/photos/28426413/pexels-photo-28426413.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'),
 ('canthurtme','books','Can''t Hurt Me','Self-Help',499.00,'https://images.pexels.com/photos/9247608/pexels-photo-9247608.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'),

 ('probasketball','sports','Pro Basketball','Basketball',1499.00,'https://images.pexels.com/photos/3621104/pexels-photo-3621104.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'),
 ('hoopset','sports','Basketball Hoop Set','Basketball',8999.00,'https://images.pexels.com/photos/1080884/pexels-photo-1080884.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'),
 ('bbshoes','sports','Basketball Shoes','Footwear',5499.00,'https://images.pexels.com/photos/2529159/pexels-photo-2529159.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'),
 ('jersey','sports','Team Jersey','Apparel',1299.00,'https://images.pexels.com/photos/700446/pexels-photo-700446.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'),
 ('dumbbell20','sports','Dumbbell Set 20kg','Fitness',3499.00,'https://images.pexels.com/photos/1552242/pexels-photo-1552242.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'),
 ('volleyball','sports','Volleyball','Volleyball',999.00,'https://images.pexels.com/photos/2444858/pexels-photo-2444858.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'),
 ('tennisracket','sports','Tennis Racket','Racket Sports',2899.00,'https://images.pexels.com/photos/1432039/pexels-photo-1432039.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'),
 ('soccerball','sports','Soccer Ball','Football',999.00,'https://images.pexels.com/photos/209977/pexels-photo-209977.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'),
 ('badmintonset','sports','Badminton Set','Racket Sports',1599.00,'https://images.pexels.com/photos/3660204/pexels-photo-3660204.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'),
 ('duffelbag','sports','Gym Duffel Bag','Accessories',1199.00,'https://images.pexels.com/photos/4761792/pexels-photo-4761792.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'),

 ('ryzen55600','computer','Ryzen 5 5600 CPU','Processor',8999.00,'https://images.pexels.com/photos/32300577/pexels-photo-32300577.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'),
 ('rtx4060','computer','RTX 4060 8GB GPU','Graphics Card',24999.00,'https://images.pexels.com/photos/1029757/pexels-photo-1029757.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'),
 ('b550','computer','B550 Motherboard','Motherboard',7499.00,'https://images.pexels.com/photos/3527162/pexels-photo-3527162.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'),
 ('ddr416gb','computer','16GB DDR4 RAM','Memory',3299.00,'https://images.pexels.com/photos/33384161/pexels-photo-33384161.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'),
 ('nvme1tb','computer','1TB NVMe SSD','Storage',5499.00,'https://images.pexels.com/photos/30758128/pexels-photo-30758128.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'),
 ('psu650','computer','650W Power Supply','Power',3999.00,'https://images.pexels.com/photos/29185662/pexels-photo-29185662.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'),
 ('atxcase','computer','ATX Mid Tower Case','Chassis',3499.00,'https://images.pexels.com/photos/34552788/pexels-photo-34552788.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'),
 ('aircooler','computer','Tower Air Cooler','Cooling',2499.00,'https://images.pexels.com/photos/343457/pexels-photo-343457.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'),
 ('monitor24','computer','24 inch Monitor','Display',8999.00,'https://images.pexels.com/photos/777001/pexels-photo-777001.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'),
 ('mechkb','computer','Mechanical Keyboard','Peripherals',2999.00,'https://images.pexels.com/photos/2588757/pexels-photo-2588757.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'),

 ('sofa3s','furniture','3-Seater Sofa','Living Room',18999.00,'https://images.pexels.com/photos/1571460/pexels-photo-1571460.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'),
 ('diningtable','furniture','Dining Table','Dining',12999.00,'https://images.pexels.com/photos/1538688/pexels-photo-1538688.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'),
 ('officechair','furniture','Office Chair','Office',5999.00,'https://images.pexels.com/photos/1350789/pexels-photo-1350789.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'),
 ('queenbed','furniture','Queen Bed Frame','Bedroom',15999.00,'https://images.pexels.com/photos/1505692/pexels-photo-1505692.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'),
 ('bookshelf5','furniture','Bookshelf 5-Tier','Storage',4999.00,'https://images.pexels.com/photos/9572370/pexels-photo-9572370.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'),
 ('wardrobe','furniture','Wardrobe Cabinet','Bedroom',10999.00,'https://images.pexels.com/photos/149366/pexels-photo-149366.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'),
 ('coffeetable','furniture','Coffee Table','Living Room',3999.00,'https://images.pexels.com/photos/1524759/pexels-photo-1524759.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'),
 ('studydesk','furniture','Study Desk','Office',6999.00,'https://images.pexels.com/photos/29304264/pexels-photo-29304264.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'),
 ('floorlamp','furniture','Floor Lamp','Lighting',1999.00,'https://images.pexels.com/photos/26546549/pexels-photo-26546549.jpeg?auto=compress&cs=tinysrgb&h=650&w=940'),
 ('storagecab','furniture','Storage Cabinet','Storage',7999.00,'https://images.pexels.com/photos/1595526/pexels-photo-1595526.jpeg?auto=compress&cs=tinysrgb&h=650&w=940')
ON CONFLICT (id) DO NOTHING;
