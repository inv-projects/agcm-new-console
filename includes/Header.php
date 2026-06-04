<?php
function getCompanyHeader($subcompany)
{
    // DEFAULT = AGCM
    $base = [
        'prefix' => 'AGCM',
        //'name'   => 'AKASHGANGA CONSTRUCTIONAL MACHINES PVT. LTD.',
        'logo'   => '/home/agcm89/public_html/erpconsole.agcm89.in/akash.jpeg',
        'addr'   => 'D-4, OLD MIDC, SATARA, MAHARASHTRA - 415004',
        'phone'  => '+91 2162 247133',
        'email'  => 'sales@akashganga.net',
        'web'    => 'www.akashganga.net',
        'gst'    => '27AAFCA9377C1ZJ',
        'cin'    => 'U29248MH1989PTC054786',
    ];

    $code = strtoupper(trim((string)$subcompany));

    switch ($code) {

        case 'AMSS':
            return [
                'prefix' => 'AMSS',
                'name'   => 'Akashganga Machine & Spares Suppliers Pvt. Ltd.',
                'logo'   => '', // ❌ NO LOGO
                'addr'   => 'D-4, OLD MIDC, SATARA, MAHARASHTRA - 415004',
                'phone'  => '+91 2162 247133',
                'email'  => 'sales@akashganga.net',
                'web'    => 'www.akashganga.net',
                'gst'    => '27AAHCA8012E1ZZ',
                'cin'    => 'U51909PN2009PTC134218',
            ];

        case 'AGCM':
        case 'AKASHGANGA':
        default:
            return $base; // always safe
    }
}
