<?php
declare(strict_types=1);

/** Starting letterheads and service templates, taken from the sample quotations. */
function seed_defaults(PDO $pdo): void
{
    $now = date('Y-m-d H:i:s');

    $letterheads = [
        // name, company, signer, phone, image, paper, top, bottom, left, right, color, underline, bank
        ['Paragon Chemical Services', 'Paragon Chemical Services', '', '+92 313 2012042', 'uploads/letterheads/paragon.jpg', 'letter', 60, 42, 20, 20, '#1f6fbf', 0, ''],
        ['Techno Chemical Service', 'Techno Chemical Services', 'Salman Ali', '0300-1110802', 'uploads/letterheads/techno.jpg', 'letter', 40, 36, 20, 20, '#c0272d', 1, ''],
        ['Shaheen Chemical Services', 'Shaheen Chemical Services', 'Abdul Rasheed', '0300-2427281', 'uploads/letterheads/shaheen.jpg', 'a4', 46, 38, 20, 20, '#1d4f91', 0, ''],
        ['Shaheen Chemical Services (new)', 'Shaheen Chemical Services', 'Abdul Rasheed', '0300-2427281', 'uploads/letterheads/shaheen-2.jpg', 'letter', 38, 46, 20, 20, '#1d4f91', 0, ''],
        ['Instant Chemical Services', 'Instant Chemical Services', 'Chakar Khan', '0300-9462316', 'uploads/letterheads/instant.jpg', 'a4', 44, 40, 20, 20, '#c0272d', 0, "Allied Bank\nPK77ABPA0010136842910018"],
        ['United Chemicals', 'United Chemicals', '', '+92 313 2012042', 'uploads/letterheads/united.jpg', 'letter', 60, 42, 20, 20, '#d0202a', 0, ''],
    ];
    $st = $pdo->prepare('INSERT INTO letterheads (name, company_name, signer_name, phone, bg_image, paper, margin_top, margin_bottom, margin_left, margin_right, accent_color, title_underline, bank_details, sort_order, active, show_signature, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,1,1,?)');
    foreach ($letterheads as $i => $l) {
        $st->execute([...$l, $i, $now]);
    }

    $roofWarranty = 'We offer a 3-year warranty on our waterproofing services, covering leakage caused by natural weather conditions such as rainwater seepage and sunlight-related cracks. The warranty does not cover damage or leakage resulting from physical impact, structural alterations, drilling, or any other external causes.';
    $pay5050 = "50% advance required before start of work.\nThe remaining 50% will be paid after the work is completed.";
    $bathWarranty = 'We provide a 2-year warranty on our bathroom waterproofing, covering one free service claim if any issue occurs during this period.';

    $steps = fn (string $heading, array $lines) => ['heading' => $heading, 'style' => 'bullets', 'body' => implode("\n", $lines)];
    $text = fn (string $heading, string $body) => ['heading' => $heading, 'style' => 'text', 'body' => $body];
    $common = fn (string $warranty) => [$text('Payment Schedule', $pay5050), $text('Warranty of Work', $warranty)];

    $services = [
        ['Roof Waterproofing (Chemical)', 'Quotation for Roof Waterproofing', 'Roof Waterproofing', 'Rate sq ft', 'Area (sq ft)', 70, [
            $steps('Steps for Waterproofing', ['Cleaning of Roof', 'Apply Primer Coat', 'Fill Cracks', 'Apply Bandage on big cracks', 'Apply First Cementitious Coat', 'Apply Canvas Cloth', 'Apply 2 Cementitious Coat']),
            ...$common($roofWarranty),
        ]],
        ['Roof Waterproofing + Heat Proofing', 'Quotation for Roof Waterproofing + Heat Proofing', 'Chemical Waterproofing + Heat Proofing', 'Rate sq ft', 'Area (sq ft)', 80, [
            $steps('Steps for Waterproofing', ['Cleaning of Roof', 'Apply Primer Coat', 'Fill Cracks', 'Apply Bandage on big cracks', 'Apply First Cementitious Coat', 'Apply Canvas Cloth', 'Apply 2 Cementitious Coat', 'Apply 2 Heat Proofing Coat']),
            ...$common('We offer 5 years warranty of our work. Warranty will be void in case of physical or any other external damage.'),
        ]],
        ['Roof Waterproofing (with Everseal)', 'Quotation for Roof Waterproofing (with Everseal)', 'Roof Waterproofing (Everseal)', 'Rate sq ft', 'Area (sq ft)', 90, [
            $steps('Steps of Work', ['Cleaning of Roof', 'Apply Primer Coat', 'Fill Cracks', 'Apply Bandages on cracks', 'Apply Canvas Cloth', 'Apply 2 coats of Cementitious coat', 'Apply 2 coats of Everseal chemical']),
            ...$common($roofWarranty),
        ]],
        ['Roof Waterproofing (Bitumen Membrane)', 'Quotation for Waterproofing (Membrane)', 'Bitumen Membrane Work (3mm)', 'Rate sq ft', 'Area (sq ft)', 160, [
            $steps('Steps of Waterproofing', ['Cleaning of Roof', 'Apply Bitumen Primer Coat', 'Apply Bitumen Membrane and press with Big Heat Gun', 'Close Joints of Membrane using small Heat Gun']),
            ...$common($roofWarranty),
        ]],
        ['Heat Proofing', 'Quotation for Heat Proofing (Chemical)', 'Heat Proofing', 'Rate sq ft', 'Area (sq ft)', 30, [
            $steps('Steps for Heat Proofing', ['Cleaning of Roof', 'Washing of Roof', 'Apply Primer Coat', 'Apply First Heat Proofing Coat', 'Apply 2nd Heat Proofing Coat']),
            ...$common('We offer 2 years warranty of our work. Warranty will be void in case of physical or any other external damage.'),
        ]],
        ['Bathroom Waterproofing (without breaking tiles)', 'Quotation for Bathroom Waterproofing', 'Washroom Waterproofing', 'Rate per washroom', 'No. of washrooms', 8000, [
            $steps('Steps of Work', ['Dry drainage points using Blower Machine', 'Pass 2 compound chemical mixed with cement in all drain points', 'Pressure the chemical again using Blower Machine', 'Filling of U-Bend of commode', 'Grouting of Tiles and Corners with chemical and cement']),
            ...$common($bathWarranty),
        ]],
        ['Bathroom Waterproofing (Chemical coating)', 'Quotation for Washroom Waterproofing (Chemical)', 'Washroom Waterproofing (Chemical)', 'Rate sq ft', 'Area (sq ft)', 120, [
            $steps('Steps for Waterproofing', ['Cleaning of Floor', 'Scraping of Floor', 'Apply Primer Coat', 'Filling of Cracks', 'Apply Hard Cementitious Coat', 'Apply two Everseal coating']),
            ...$common($bathWarranty),
        ]],
        ['Water Tank Waterproofing', 'Quotation for Tank Waterproofing (Chemical)', 'Tank Waterproofing', 'Rate sq ft', 'Area (sq ft)', 100, [
            $steps('Steps for Waterproofing', ['Scraping of Tank', 'Cleaning of Tank', 'Apply Grinding on different patches', 'Apply Primer Coat', 'Filling of Cracks', 'Apply two Cementitious Coat on all 4 walls']),
            ...$common('We offer a 3-year warranty for the water tank, covering leakage caused by natural conditions. The warranty does not cover damage resulting from physical impact, structural alterations, drilling, or any other external causes.'),
        ]],
        ['Wall Waterproofing', 'Quotation for Wall Waterproofing (Chemical)', 'Wall Waterproofing (Chemical Based)', 'Rate sq ft', 'Area (sq ft)', 100, [
            $steps('Steps for Waterproofing', ['Remove Paint using Scraper', 'Apply Grinder on entire wall', 'Apply two Cementitious coating']),
            ...$common($roofWarranty),
        ]],
        ['Basement Waterproofing', 'Quotation for Basement Waterproofing', 'Basement Waterproofing + Repair', 'Rate sq ft', 'Area (sq ft)', 600, [
            ['heading' => 'Steps of Work', 'style' => 'numbered', 'body' => implode("\n", ['Remove all weak, loose plaster and concrete from the leaking area.', 'Brush and wash away all dust, dirt and loose particles.', 'Fill any cracks or holes with repair mortar and let it set.', 'Cure the repaired mortar with water for 2-3 days before coating.', 'Wet the clean concrete slightly so it is damp, not dripping wet.', 'Apply the first coat of waterproofing chemical and let it dry for 4-6 hours.', 'Apply the second coat in the opposite direction and let it set overnight.'])],
            ...$common($roofWarranty),
        ]],
        ['Expansion Joints', 'Quotation for Expansion Joints', 'Expansion Joint Treatment', 'Rate per running ft', 'Running ft', 1200, [
            $steps('Steps of Work', ['Remove old material from Expansion Joints', 'Apply Backer Rod', 'Apply Softseal chemical']),
            ...$common($roofWarranty),
        ]],
        ['Termite Proofing', 'Quotation for Termite Proofing Services', 'Foundation Termite Proofing', 'Rate sq ft', 'Area (sq ft)', 60, [
            $steps('Steps of Work', ['Drilling 1 1/2 ft depth in every 3 ft', 'Add Termite solution liquid in each drilled hole', 'Spray termite chemical on all open spaces including sand, walls etc']),
            ...$common('We offer 2 years warranty of our work.'),
        ]],
        ['Floor Mason Work', 'Quotation for Floor Mason Work', 'Floor Mason Work (with material + labor)', 'Rate sq ft', 'Area (sq ft)', 0, [
            $steps('Steps for Leveling & Waterproof Concrete Pouring', ['Chip and clean the existing concrete floor', 'Mark floor levels and fix level markers (Thiya)', 'Mix RMC chemical waterproofing directly into the concrete batch', 'Pour 3-inch thick concrete layer using cement, sand and crushed stone', 'Level the concrete surface using a straightedge bar', 'Smooth the surface with a trowel finish', 'Cure the concrete floor with water']),
            $text('Payment Schedule', $pay5050),
        ]],
        ['Epoxy Flooring', 'Quotation for Epoxy Flooring – 300 Microns Minimum DFT', 'Epoxy Flooring (300 microns)', 'Rate sq ft', 'Area (sq ft)', 0, [
            ['heading' => 'Steps of Epoxy Flooring', 'style' => 'numbered', 'body' => implode("\n", ['Surface Preparation: mechanical grinding, removal of dust, grease and loose particles, minor crack repairs.', 'Moisture Barrier: moisture-resistant epoxy barrier where required.', 'Epoxy Primer Coat to seal the concrete pores.', 'Scratch / Leveling Coat to fill pinholes and minor imperfections.', 'Final Epoxy Coat for a seamless, durable, chemical and abrasion resistant finish.', 'Quality Inspection & Finishing.'])],
            $text('Payment Schedule', $pay5050),
        ]],
        ['Materials / Product Supply', 'Bill for Waterproofing Items', 'SBR', 'Rate', 'Quantity', 0, [
            $text('Payment Schedule', '100% payment on delivery.'),
        ]],
    ];
    $st = $pdo->prepare('INSERT INTO services (name, title, item_description, rate_label, qty_label, default_rate, sections, sort_order, active, created_at) VALUES (?,?,?,?,?,?,?,?,1,?)');
    foreach ($services as $i => $s) {
        $s[6] = json_encode($s[6], JSON_UNESCAPED_UNICODE);
        $st->execute([...$s, $i, $now]);
    }

    $pdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?)')->execute(['currency', 'Rs']);
}
