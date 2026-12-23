-- The texts of the sections, layouts and blocks of one page, in one language
-- and the language-neutral ones ('*').

SELECT cms_texts.*
FROM cms_texts
JOIN cms_blocks ON block_node_id = text_node_id
WHERE block_page_node_id = :pageNodeId
	AND ( text_language_iso = :lang OR text_language_iso = '*' )

-- :pageNodeId
-- :lang
