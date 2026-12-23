-- The sections, layouts and blocks of one page, in sibling order.
--
-- `block_page_node_id` is the shortcut to the page, so the whole tree comes
-- in one statement; BlockTree hangs the rows together by parent.

SELECT
	cms_nodes.*,
	cms_blocks.*
FROM cms_blocks
JOIN cms_nodes ON node_id = block_node_id
WHERE block_page_node_id = :pageNodeId
	AND node_is_trashed = 0
ORDER BY node_ordering, node_id

-- :pageNodeId
