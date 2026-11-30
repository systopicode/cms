<?php
// ?media=<group>: the sidebar of the Media Library list (media/sidebar/).
if ($this->mediaView() !== null) {
	$this->withChild('media', 'sidebar');
	return;
}
$this->withChild('sidebar', 'main');
