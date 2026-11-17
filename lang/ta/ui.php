<?php

/*
| Tamil strings for the browser scripts: DataTables, Select2 and the t('...') strings in public/js and the page scripts.
| The 'js' keys are the English text used in the scripts; anything missing stays in English.
*/

return [
    'datatables' => [
        'emptyTable' => 'அட்டவணையில் தரவு எதுவும் இல்லை',
        'info' => '_TOTAL_ பதிவுகளில் _START_ முதல் _END_ வரை காட்டப்படுகிறது',
        'infoEmpty' => '0 பதிவுகளில் 0 முதல் 0 வரை',
        'infoFiltered' => '(மொத்தம் _MAX_ பதிவுகளில் இருந்து வடிகட்டப்பட்டது)',
        'lengthMenu' => '_MENU_ பதிவுகளைக் காட்டு',
        'loadingRecords' => 'ஏற்றுகிறது…',
        'processing' => 'செயலாக்கப்படுகிறது…',
        'search' => 'தேடு:',
        'zeroRecords' => 'பொருந்தும் பதிவுகள் எதுவும் கிடைக்கவில்லை',
        'paginate' => ['first' => 'முதல்', 'last' => 'கடைசி', 'next' => 'அடுத்து', 'previous' => 'முந்தையது'],
        'aria' => ['sortAscending' => ': ஏறுவரிசையில் அடுக்க இயக்கவும்', 'sortDescending' => ': இறங்குவரிசையில் அடுக்க இயக்கவும்'],
    ],
    'select2' => [
        'noResults' => 'எதுவும் கிடைக்கவில்லை',
        'searching' => 'தேடுகிறது…',
        'loadingMore' => 'மேலும் ஏற்றுகிறது…',
        'inputTooShort' => 'மேலும் எழுத்துகளை உள்ளிடவும்',
    ],
    'js' => require __DIR__.'/ui_js.php',
];
