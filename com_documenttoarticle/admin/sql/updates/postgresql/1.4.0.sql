CREATE TABLE IF NOT EXISTS "#__documenttoarticle_imports" (
	"article_id" integer NOT NULL,
	"type" varchar(10) NOT NULL DEFAULT '',
	"created" timestamp without time zone NOT NULL,
	PRIMARY KEY ("article_id")
);
