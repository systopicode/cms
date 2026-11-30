-- The agreement row of one settings tree (cms_setting_files), or none yet.
-- Columns by name, not `*`: a column the model declares and the table lacks
-- fails here with 1054, and the provisioner adds it.
SELECT setting_file_id, setting_file_tree, setting_file_instance, setting_file_hash,
       setting_file_mtime, setting_file_size, setting_file_base, setting_file_report,
       setting_file_unknown, setting_file_reconciled_at
FROM cms_setting_files
WHERE setting_file_tree = :tree
LIMIT 1
