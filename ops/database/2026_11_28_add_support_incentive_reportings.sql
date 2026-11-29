-- Keep every eligible Visit and its Form Support as QC evidence for the
-- single daily incentive record. Apply manually after deploying the app.

CREATE TABLE `support_incentive_reportings` (
  `support_incentive_id` bigint unsigned NOT NULL,
  `reporting_id` char(26) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`support_incentive_id`, `reporting_id`),
  KEY `idx_support_incentive_reportings_reporting` (`reporting_id`),
  CONSTRAINT `fk_support_incentive_reportings_incentive`
    FOREIGN KEY (`support_incentive_id`) REFERENCES `support_incentives` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_support_incentive_reportings_reporting`
    FOREIGN KEY (`reporting_id`) REFERENCES `reportings` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Preserve existing evidence and make it part of the new multi-report relation.
INSERT IGNORE INTO `support_incentive_reportings` (`support_incentive_id`, `reporting_id`)
SELECT `id`, `reporting_id`
FROM `support_incentives`
WHERE `reporting_id` IS NOT NULL;
