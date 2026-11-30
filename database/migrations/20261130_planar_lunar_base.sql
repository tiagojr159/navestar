-- Keep the lunar base and every docked ship on the physical XZ plane.
-- Its height remains a client-side visual offset from the world catalog.
UPDATE space_stations SET pos_y=0 WHERE code='luna-base';
UPDATE ships
SET pos_y=0
WHERE docked_station_id=(SELECT id FROM space_stations WHERE code='luna-base' LIMIT 1);
