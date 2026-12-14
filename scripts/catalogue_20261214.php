<?php
declare(strict_types=1);

// Prices are INR. Each photo caption corresponds to one numbered WebP asset.
$classicViews = [
    'Tumbler with lid, straight and bent straws and cleaning brush',
    'Drinking from the tumbler at a desk',
    'Lid, handle and straw accessories',
    'Tumbler measurements and tapered base',
    'Carrying the tumbler by its handle',
    'Tumbler, two reusable straws and cleaning brush in the pack',
];
$marbleViews = [
    'Marble tumbler with matching handle, lid and bent straw',
    'Using the tumbler at a desk',
    'Measurements of the 1.2 litre tumbler',
    'Close-up of the lid, handle, finish and straw',
    'Using the tumbler in a parked car',
    'Cutaway of the insulated steel body',
];

return [
    'usb-milk-frother'=>[
        'title'=>'3-Speed USB Rechargeable Milk Frother',
        'subtitle'=>'Detachable stainless steel whisk',
        'description'=>'Whisk milk for a cappuccino, mix hot chocolate or blend a matcha latte. Switch between three speeds with one button, then detach the whisk to rinse it.',
        'specs'=>[
            'Model'=>'VAY-MF-4S-BLK_4','Speeds'=>'3 with LED indicators','Charging'=>'USB Type-C',
            'Materials'=>'ABS body and stainless steel whisk',
            'Care'=>'Wash the detached whisk by hand. Wipe the motor unit clean and keep it out of water.',
        ],
        'box'=>'1 handheld milk frother, 1 stainless steel whisk and 1 USB Type-C charging cable',
        'variants'=>[
            ['B0HP2892SZ','VY-FRO-USB','Colour','Black',249,599,[
                'Black handheld frother with whisk, charging cable and box',
                'Frothing milk and mixing drinks',
                'Frother, whisk attachment and USB cable',
                'Attaching, charging and using the frother',
                'Whisk, power button and speed indicators',
                'USB charging port and handheld controls',
            ]],
        ],
    ],
    'cl-671-lamp-speaker'=>[
        'title'=>'CL-671 Touch LED Lamp with Bluetooth Speaker',
        'subtitle'=>'7 colours and adjustable warm light',
        'description'=>'Tap the top to adjust the bedside light or choose from seven colours. Play music wirelessly over Bluetooth, connect an AUX cable or use a TF card.',
        'specs'=>[
            'Model'=>'CL-671','Light'=>'Touch control, 3 warm brightness levels and 7 colour modes',
            'Audio'=>'Bluetooth, TF card and AUX input','Power'=>'Rechargeable battery with USB charging',
            'Size'=>'10 × 10 × 12 cm (D × W × H)','Weight'=>'190 g',
        ],
        'box'=>'1 LED lamp with built-in Bluetooth speaker, 1 USB charging cable and retail box',
        'variants'=>[
            ['B0HP25W196','VY-LMP-CL671','Colour','White',499,999,[
                'White CL-671 lamp with speaker grille and playback buttons',
                'Warm white bedside lamp paired with a phone',
                'Warm brightness levels and seven light colours',
                'Playback buttons, speaker grille and input ports',
                'Lamp, USB cable and retail packaging',
                'Touch controls and audio playback options',
            ]],
        ],
    ],
    'spray-pour-oil-dispenser'=>[
        'title'=>'500 ml 2-in-1 Glass Oil Dispenser',
        'subtitle'=>'Refillable oil sprayer & pourer',
        'description'=>'Mist vegetables before air frying or pour a steady drizzle over a salad. The refillable glass bottle lets you switch between a fine spray and a pour without changing lids.',
        'specs'=>[
            'Capacity'=>'500 ml','Bottle'=>'Glass','Weight'=>'200 g','Care'=>'Hand wash only',
            'Uses'=>'Cooking, grilling, air frying and dressing salads',
        ],
        'box'=>'1 glass bottle with a spray-and-pour lid and handle in the selected colour',
        'variants'=>[
            ['B0HN7QYPQ9','VY-OIL-GRN-PLN','Colour','Green Plain',239,599,[
                'Plain glass oil dispenser with green lid, handle and retail box',
                'Drizzling oil on a salad and spraying a grill',
                'Green spray nozzle, refillable bottle and grip handle',
                'Green dispenser applying a fine mist of oil',
                'Oil dispenser for salads, roasting and everyday cooking',
                'Spray and pour functions compared with a pour-only bottle',
            ]],
        ],
    ],
    'tumblers-classic'=>[
        'title'=>'Classic 1.2 L Insulated Tumbler',
        'subtitle'=>'Handle, 2 reusable straws and brush',
        'description'=>'Keep your drink close through a long workday. This 1,200 ml stainless steel tumbler has double-wall vacuum insulation, a large handle and a tapered base. Choose a straight or bent straw to suit how you sip.',
        'specs'=>[
            'Model'=>'VAY-TMB-1200','Capacity'=>'1.2 L (1,200 ml)','Material'=>'Stainless steel',
            'Insulation'=>'Double-wall vacuum','Size'=>'14 × 26.5 cm (W × H)','Care'=>'Hand wash only',
        ],
        'box'=>'1 tumbler with lid, 2 reusable straws (straight and bent) and 1 cleaning brush',
        'variants'=>[
            ['B0HQ4YTTGH','VY-TMB-CLS-BLK','Colour','Black',999,1699,$classicViews],
            ['B0HQ4YX5LR','VY-TMB-CLS-GRD','Colour','Gradient',999,1699,$classicViews],
        ],
    ],
    'mesh-dishwashing-cloth-10'=>[
        'title'=>'Dual-Layer Mesh Dishwashing Cloths',
        'subtitle'=>'Pack of 10 reusable scrubbers',
        'description'=>'Use the flexible mesh to scrub utensils, pans and sink corners. Each square cloth folds around handles and rims. Rinse after use and hang to dry.',
        'specs'=>[
            'Model'=>'VAY-DWC-10','Pack size'=>'10 cloths','Colour'=>'Grey',
            'Construction'=>'Dual-layer mesh','Cloth size'=>'Approx. 20 × 20 cm','Care'=>'Hand wash only. Test on a small area before cleaning delicate finishes.',
        ],
        'box'=>'10 reusable mesh dishwashing cloths',
        'variants'=>[
            ['B0HMWY8PPX','VY-MSH-10','Pack size','Pack of 10',199,599,[
                'Stack of ten grey Vayuro dishwashing cloths',
                'Cleaning dishes, a range hood, a grill and a sink',
                'Mesh cloth in use on kitchen utensils and glassware',
                'Square cloth dimensions and dual-layer mesh',
                'Rinsing a mesh cloth beside a conventional scrubber',
                'Scrubbing a tap, cups, cookware and kitchen surfaces',
            ]],
        ],
    ],
    'tumblers-marble'=>[
        'title'=>'Marble 1.2 L Insulated Tumbler',
        'subtitle'=>'Gold-veined finish and reusable straw',
        'description'=>'Choose an ocean blue or royal purple marble pattern with gold detailing. The insulated stainless steel tumbler holds 1,200 ml and comes with a matching handle, lid and reusable bent straw.',
        'specs'=>[
            'Model'=>'VAY-MRB-1200','Capacity'=>'1.2 L (1,200 ml)','Material'=>'Stainless steel',
            'Size'=>'14 × 26.5 cm (W × H)','Weight'=>'470 g','Care'=>'Hand wash only',
        ],
        'box'=>'1 insulated tumbler with lid and 1 reusable drinking straw',
        'variants'=>[
            ['B0HQ742L3H','VY-TMB-MRB-OBL','Finish','Ocean Blue Gold Marble',999,1999,$marbleViews],
            ['B0HQ729NH6','VY-TMB-MRB-PUR','Finish','Royal Purple Gold Marble',999,1999,$marbleViews],
        ],
    ],
];
