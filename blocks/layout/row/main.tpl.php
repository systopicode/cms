<?php
/**
 * Side by side, each as wide as its content (flex).
 *
 * @var \Systopic\Cms\Blocks\BlockNode $this
 */
?>
<div class="cms-row"<?= $this->attributes([
    'data-gap' => $this->prop('gap'),
    'data-justify' => $this->prop('justify'),
    'data-align' => $this->prop('align'),
    'data-wrap' => $this->prop('wrap') ? 'true' : null,
    'data-variant' => $this->prop('variant'),
]) ?>>
<?php $this->children(); ?>
</div>
