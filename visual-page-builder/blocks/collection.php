<?php
if (realpath(__FILE__) === realpath($_SERVER['SCRIPT_FILENAME'] ?? '')) { http_response_code(403); exit; }
$list = vpb_collection_html($b);
if ($list === '') return;
?>
<section<?php echo vpb_anchor_attr($b); ?> <?php echo vpb_attrs($b, 'vpb-c vpb-c-collection'); ?>>
    <div class="vpb-c-container vpb-c-wide">
        <?php if ($b['eyebrow'] !== ''): ?><p class="vpb-c-eyebrow"><?php echo hsc($b['eyebrow']); ?></p><?php endif; ?>
        <?php if ($b['title'] !== ''): ?><h2 class="vpb-c-title"><?php echo hsc($b['title']); ?></h2><?php endif; ?>
        <?php echo $list; ?>
        <?php $more = vpb_btn($b['more_label'], $b['more_url'], true); if ($more !== ''): ?><div class="vpb-c-btns vpb-c-more"><?php echo $more; ?></div><?php endif; ?>
    </div>
</section>
