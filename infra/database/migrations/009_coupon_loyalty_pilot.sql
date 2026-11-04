-- Protótipo CTF: cupons que concedem pontos do Clube Cesar.
-- Sem unicidade (user_id, coupon_id) por projeto: a validação de limite acontece
-- separada da gravação, expondo um erro de concorrência para o laboratório.
ALTER TABLE coupons
    ADD COLUMN IF NOT EXISTS bonus_points INT UNSIGNED NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS max_redemptions_per_user INT UNSIGNED NOT NULL DEFAULT 0;

CREATE TABLE IF NOT EXISTS coupon_redemptions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    coupon_id BIGINT UNSIGNED NOT NULL,
    points_awarded INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_coupon_redemptions_user_coupon (user_id, coupon_id),
    CONSTRAINT fk_coupon_redemption_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_coupon_redemption_coupon FOREIGN KEY (coupon_id) REFERENCES coupons(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
