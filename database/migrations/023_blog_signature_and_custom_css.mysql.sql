UPDATE blogs SET custom_css='' WHERE custom_css IS NULL;

ALTER TABLE blog_metadata
    MODIFY signature MEDIUMTEXT NULL;
