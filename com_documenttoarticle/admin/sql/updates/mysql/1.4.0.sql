CREATE TABLE IF NOT EXISTS `#__documenttoarticle_imports` (
	`article_id` int unsigned NOT NULL,
	`type` varchar(10) NOT NULL DEFAULT '',
	`created` datetime NOT NULL,
	PRIMARY KEY (`article_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci;
