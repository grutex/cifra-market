UPDATE orders o
SET reward_flag = NULL
WHERE o.reward_flag = 'ESQUENTA["tio_patinhas":"058b67e90d941997a280a963ab6709b694bd0154c338d6628f8e9fc72e1e0673"]'
  AND NOT EXISTS (
      SELECT 1 FROM order_items oi
      WHERE oi.order_id = o.id
        AND oi.product_id = 11
        AND oi.unit_price_cents >= 6553499
        AND o.total_cents >= 6553499 * oi.quantity
  );
