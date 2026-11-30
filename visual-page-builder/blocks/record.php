<?php
if (realpath(__FILE__) === realpath($_SERVER['SCRIPT_FILENAME'] ?? '')) { http_response_code(403); exit; }
$record = $b['record'] !== '' ? vpb_record_load($b['record']) : null;
if ($record === null) return;
$card = $b['display'] === 'card';
?>
<section<?php echo vpb_anchor_attr($b); ?> <?php echo vpb_attrs($b, 'vpb-c vpb-c-record'); ?>>
    <div class="vpb-c-container <?php echo $card ? 'vpb-c-narrow' : 'vpb-c-wide'; ?>">
        <?php echo vpb_record_html($record['type'], $record['item'], ['display' => $card ? 'card' : 'band', 'show' => $b['show'], 'reverse' => !empty($b['reverse']), 'link' => !empty($b['showlink']), 'level' => 2]); ?>
    </div>
</section>
