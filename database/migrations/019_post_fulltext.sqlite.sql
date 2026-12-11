CREATE VIRTUAL TABLE posts_fts USING fts5(title, excerpt, body_markdown, content='posts', content_rowid='id', tokenize='unicode61 remove_diacritics 2');
CREATE TRIGGER posts_fts_insert AFTER INSERT ON posts BEGIN INSERT INTO posts_fts(rowid,title,excerpt,body_markdown) VALUES(new.id,new.title,new.excerpt,new.body_markdown); END;
CREATE TRIGGER posts_fts_delete BEFORE DELETE ON posts BEGIN INSERT INTO posts_fts(posts_fts,rowid,title,excerpt,body_markdown) VALUES('delete',old.id,old.title,old.excerpt,old.body_markdown); END;
CREATE TRIGGER posts_fts_update_before BEFORE UPDATE OF title,excerpt,body_markdown ON posts BEGIN INSERT INTO posts_fts(posts_fts,rowid,title,excerpt,body_markdown) VALUES('delete',old.id,old.title,old.excerpt,old.body_markdown); END;
CREATE TRIGGER posts_fts_update_after AFTER UPDATE OF title,excerpt,body_markdown ON posts BEGIN INSERT INTO posts_fts(rowid,title,excerpt,body_markdown) VALUES(new.id,new.title,new.excerpt,new.body_markdown); END;
INSERT INTO posts_fts(posts_fts) VALUES('rebuild');
