<?php
$d = json_decode(file_get_contents(__DIR__.'/s_clout.json'), true);
file_put_contents(__DIR__.'/s_tok.txt', $d['token'] ?? '');
echo 'client_id='.($d['client']['id'] ?? '-').' code='.($d['client']['system_code'] ?? '-').PHP_EOL;
