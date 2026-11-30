<?php
if (realpath(__FILE__) === realpath($_SERVER['SCRIPT_FILENAME'] ?? '')) { http_response_code(403); exit; }
if ($b['layoutkey'] === '') return;
echo vpb_layout_ref_html($b['layoutkey']);
