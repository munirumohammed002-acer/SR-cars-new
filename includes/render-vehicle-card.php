<?php
declare(strict_types=1);

// Renders a single vehicle card HTML fragment for use in JS-updated lists.
// Returns a string containing complete inner markup for a vehicle card.
if (!function_exists('renderVehicleCard')) {
    function renderVehicleCard(PDO $pdo, array $vehicle, string $defaultRegion = 'All Regions'): string
    {
        $photo = '';
        try {
            if (function_exists('srVehiclePhotoFromDatabase')) {
                $photo = srVehiclePhotoFromDatabase($pdo, (int) ($vehicle['vehicle_id'] ?? 0), (string) ($vehicle['make'] ?? ''), (string) ($vehicle['model'] ?? ''));
            }
        } catch (Throwable $e) {
            $photo = '';
        }

        $label = strtolower(trim((string) (($vehicle['make'] ?? '') . ' ' . ($vehicle['model'] ?? ''))));
        $regionAttr = htmlspecialchars((string) ($vehicle['region'] ?? $defaultRegion), ENT_QUOTES, 'UTF-8');
        $rate = htmlspecialchars(number_format((float) ($vehicle['base_rate'] ?? 0), 2), ENT_QUOTES, 'UTF-8');
        $transmission = htmlspecialchars((string) ($vehicle['transmission'] ?? ''), ENT_QUOTES, 'UTF-8');
        $year = htmlspecialchars((string) ($vehicle['year'] ?? ''), ENT_QUOTES, 'UTF-8');
        $makeModel = htmlspecialchars((string) ($vehicle['make'] ?? '') . ' ' . (string) ($vehicle['model'] ?? ''), ENT_QUOTES, 'UTF-8');
        $instant = !empty($vehicle['instant_book_enabled']);

        $card = '';
        $card .= '<div class="bg-white rounded-3xl overflow-hidden shadow-sm hover:shadow-2xl transition-all duration-300 group border border-gray-100" data-vehicle-card="true" data-make-model="' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '" data-rate="' . $rate . '" data-transmission="' . htmlspecialchars(strtolower((string)$transmission), ENT_QUOTES, 'UTF-8') . '" data-region="' . $regionAttr . '">';
        $card .= '<div class="h-60 relative overflow-hidden">';
        $card .= '<img src="' . htmlspecialchars($photo ?: '/assets/images/placeholder-car.jpg', ENT_QUOTES, 'UTF-8') . '" alt="' . $makeModel . '" class="w-full h-full object-cover group-hover:scale-110 transition-transform duration-500">';
        $card .= '<div class="absolute top-4 left-4 ' . ($instant ? 'bg-brand text-yellow-400' : 'bg-green-500 text-white') . ' text-[10px] font-black px-3 py-1 rounded-full uppercase">' . ($instant ? 'Instant Booking' : 'Verified') . '</div>';
        $card .= '</div>';
        $card .= '<div class="p-6">';
        $card .= '<div class="flex justify-between items-start mb-2">';
        $card .= '<h3 class="text-xl font-black text-gray-900 uppercase">' . $makeModel . '</h3>';
        $card .= '<span class="bg-gray-100 text-brand text-[10px] font-bold px-2 py-1 rounded">' . $year . '</span>';
        $card .= '</div>';
        $card .= '<p class="text-gray-500 text-sm mb-6 flex items-center gap-2"><span class="font-bold">' . $transmission . '</span> • <span class="font-bold">' . htmlspecialchars((string) ($vehicle['fuel_type'] ?? ''), ENT_QUOTES, 'UTF-8') . '</span></p>';
        $card .= '<div class="flex items-center justify-between pt-6 border-t border-gray-50">';
        $card .= '<div><p class="text-2xl font-black text-brand">GHS ' . $rate . '<span class="text-xs text-gray-400 font-bold uppercase tracking-tighter">/day</span></p></div>';
        $card .= '<a href="details.php?id=' . urlencode((string) ($vehicle['vehicle_id'] ?? '')) . '" class="px-6 py-2.5 bg-brand text-white rounded-xl font-bold text-sm hover:bg-yellow-400 hover:text-brand transition">Rent Now</a>';
        $card .= '</div></div></div>';

        return $card;
    }
}
