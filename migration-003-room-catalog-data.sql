-- ContentLab assignment #2: populate meaningful studio room details.
-- Safe to run more than once. Existing non-empty administrator data is preserved.
SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;

UPDATE rooms SET
  area_m2 = CASE WHEN area_m2 = 0 THEN CASE id WHEN 1 THEN 65 WHEN 2 THEN 42 WHEN 3 THEN 58 ELSE area_m2 END ELSE area_m2 END,
  ceiling_height_m = CASE WHEN ceiling_height_m = 0 THEN CASE id WHEN 1 THEN 4.00 WHEN 2 THEN 3.20 WHEN 3 THEN 3.00 ELSE ceiling_height_m END ELSE ceiling_height_m END,
  basic_equipment = COALESCE(NULLIF(basic_equipment, ''), CASE id
    WHEN 1 THEN 'Белая циклорама; импульсный свет; стойки и фоны'
    WHEN 2 THEN 'RGB-свет; неоновые декорации; дым-машина'
    WHEN 3 THEN 'Естественный свет; интерьерная мебель; зона отдыха'
    ELSE basic_equipment END),
  studio_rules = COALESCE(NULLIF(studio_rules, ''), CASE id
    WHEN 1 THEN 'Бережно относитесь к циклораме и оборудованию. Уборка после съёмки входит в аренду.'
    WHEN 2 THEN 'Используйте дым-машину и световое оборудование по инструкции администратора.'
    WHEN 3 THEN 'Не перемещайте крупную мебель без согласования с администратором.'
    ELSE studio_rules END),
  photo_url = CASE id
    WHEN 1 THEN COALESCE(NULLIF(photo_url, ''), 'https://images.unsplash.com/photo-1531058020387-3be344556be6?auto=format&fit=crop&w=1200&q=85')
    WHEN 2 THEN COALESCE(NULLIF(photo_url, ''), 'https://images.unsplash.com/photo-1519608487953-e999c86e7455?auto=format&fit=crop&w=1200&q=85')
    WHEN 3 THEN COALESCE(NULLIF(photo_url, ''), 'https://images.unsplash.com/photo-1600210492486-724fe5c67fb0?auto=format&fit=crop&w=1200&q=85')
    ELSE photo_url END
WHERE id IN (1, 2, 3);

UPDATE rooms SET description = CASE id
  WHEN 1 THEN 'Светлый зал с белой циклорамой для фото- и видеосъёмки.'
  WHEN 2 THEN 'Неоновый свет и выразительная атмосфера для яркого контента.'
  WHEN 3 THEN 'Уютный интерьерный зал для съёмок и предметного контента.'
  ELSE description END
WHERE id IN (1, 2, 3);

INSERT INTO room_gallery (room_id, image_url, alt_text, sort_order)
SELECT 1, 'https://images.unsplash.com/photo-1531058020387-3be344556be6?auto=format&fit=crop&w=1200&q=85', 'Зал с циклорамой', 1
WHERE EXISTS (SELECT 1 FROM rooms WHERE id = 1)
  AND NOT EXISTS (SELECT 1 FROM room_gallery WHERE room_id = 1 AND image_url = 'https://images.unsplash.com/photo-1531058020387-3be344556be6?auto=format&fit=crop&w=1200&q=85');

INSERT INTO room_gallery (room_id, image_url, alt_text, sort_order)
SELECT 2, 'https://images.unsplash.com/photo-1519608487953-e999c86e7455?auto=format&fit=crop&w=1200&q=85', 'Неоновая комната', 1
WHERE EXISTS (SELECT 1 FROM rooms WHERE id = 2)
  AND NOT EXISTS (SELECT 1 FROM room_gallery WHERE room_id = 2 AND image_url = 'https://images.unsplash.com/photo-1519608487953-e999c86e7455?auto=format&fit=crop&w=1200&q=85');

INSERT INTO room_gallery (room_id, image_url, alt_text, sort_order)
SELECT 3, 'https://images.unsplash.com/photo-1600210492486-724fe5c67fb0?auto=format&fit=crop&w=1200&q=85', 'Интерьерный зал', 1
WHERE EXISTS (SELECT 1 FROM rooms WHERE id = 3)
  AND NOT EXISTS (SELECT 1 FROM room_gallery WHERE room_id = 3 AND image_url = 'https://images.unsplash.com/photo-1600210492486-724fe5c67fb0?auto=format&fit=crop&w=1200&q=85');
