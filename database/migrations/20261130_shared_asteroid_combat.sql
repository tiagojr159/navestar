CREATE TABLE IF NOT EXISTS world_asteroid_combat_state (
  asteroid_code VARCHAR(24) NOT NULL,
  pos_x DOUBLE NOT NULL,
  pos_z DOUBLE NOT NULL,
  damage TINYINT UNSIGNED NOT NULL DEFAULT 0,
  respawn_at_ms BIGINT UNSIGNED NOT NULL DEFAULT 0,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (asteroid_code),
  KEY ix_world_asteroid_area (pos_x,pos_z),
  KEY ix_world_asteroid_respawn (respawn_at_ms)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
