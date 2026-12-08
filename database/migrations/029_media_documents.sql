-- 2026-12-03: Media accepts PDF documents (summaries, price list, legal documents) as kind "document".
ALTER TABLE media MODIFY kind ENUM('image', 'video', 'document') NOT NULL DEFAULT 'image';
