<?php
/**
 * Seasonal Pricing Engine
 * Handles all pricing calculations with seasonal rate multipliers
 */

declare(strict_types=1);

class SeasonalPricingEngine
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Ensure seasonal pricing tables exist
     */
    public function ensureTablesExist(): void
    {
        $this->pdo->exec(
            "CREATE TABLE IF NOT EXISTS Vehicle_Seasonal_Rates (
                seasonal_rate_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                vehicle_id BIGINT UNSIGNED NOT NULL,
                season_name VARCHAR(100) NOT NULL,
                season_type ENUM('Peak', 'Regular', 'Off-Season') DEFAULT 'Regular',
                start_date DATE NOT NULL,
                end_date DATE NOT NULL,
                base_rate_multiplier DECIMAL(5, 2) DEFAULT 1.00,
                description VARCHAR(255),
                is_active TINYINT(1) DEFAULT 1,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                CONSTRAINT fk_seasonal_rate_vehicle FOREIGN KEY (vehicle_id) REFERENCES Vehicles(vehicle_id) ON DELETE CASCADE,
                KEY idx_vehicle_id (vehicle_id),
                KEY idx_start_date (start_date),
                KEY idx_end_date (end_date)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $this->pdo->exec(
            "CREATE TABLE IF NOT EXISTS Vehicle_Blocked_Dates (
                blocked_date_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                vehicle_id BIGINT UNSIGNED NOT NULL,
                blocked_date DATE NOT NULL,
                reason VARCHAR(255),
                created_by BIGINT UNSIGNED NOT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT fk_blocked_vehicle FOREIGN KEY (vehicle_id) REFERENCES Vehicles(vehicle_id) ON DELETE CASCADE,
                CONSTRAINT fk_blocked_created_by FOREIGN KEY (created_by) REFERENCES Users(user_id) ON DELETE CASCADE,
                UNIQUE KEY uq_vehicle_date (vehicle_id, blocked_date)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    }

    /**
     * Get the applicable seasonal rate multiplier for a given date range and vehicle
     *
     * @param int $vehicleId Vehicle ID
     * @param DateTime $startDate Rental start date
     * @param DateTime $endDate Rental end date
     * @return float Weighted average multiplier
     */
    public function getMultiplierForDateRange(int $vehicleId, DateTime $startDate, DateTime $endDate): float
    {
        $this->ensureTablesExist();

        if ($vehicleId <= 0) {
            return 1.0;
        }

        // Fetch all active seasonal rates for this vehicle
        $stmt = $this->pdo->prepare(
            'SELECT seasonal_rate_id, start_date, end_date, base_rate_multiplier 
             FROM Vehicle_Seasonal_Rates 
             WHERE vehicle_id = :vehicle_id AND is_active = 1 
             ORDER BY start_date ASC'
        );
        $stmt->execute(['vehicle_id' => $vehicleId]);
        $seasonalRates = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($seasonalRates)) {
            return 1.0;
        }

        $totalDays = 0;
        $weightedMultiplier = 0.0;

        // Iterate through each day in the rental period
        $current = clone $startDate;
        while ($current < $endDate) {
            $currentDate = $current->format('Y-m-d');
            $dayMultiplier = 1.0;

            // Find the first matching seasonal rate for this day
            foreach ($seasonalRates as $rate) {
                $rateStart = new DateTime($rate['start_date']);
                $rateEnd = new DateTime($rate['end_date']);
                $rateEnd->modify('+1 day'); // Make end date inclusive

                if ($current >= $rateStart && $current < $rateEnd) {
                    $dayMultiplier = (float) $rate['base_rate_multiplier'];
                    break;
                }
            }

            $weightedMultiplier += $dayMultiplier;
            $totalDays++;
            $current->modify('+1 day');
        }

        // Calculate average multiplier
        $avgMultiplier = $totalDays > 0 ? ($weightedMultiplier / $totalDays) : 1.0;

        // Ensure multiplier stays within reasonable bounds
        return max(0.1, min(10.0, $avgMultiplier));
    }

    /**
     * Calculate rental cost with seasonal pricing
     *
     * @param int $vehicleId Vehicle ID
     * @param float $baseRate Base daily rate
     * @param DateTime $startDate Rental start date
     * @param DateTime $endDate Rental end date
     * @param bool $applyChauffeur Whether chauffeur service is included
     * @return array Pricing breakdown
     */
    public function calculateRentalCost(
        int $vehicleId,
        float $baseRate,
        DateTime $startDate,
        DateTime $endDate,
        bool $applyChauffeur = false
    ): array {
        $this->ensureTablesExist();

        // Calculate number of rental days
        $interval = $startDate->diff($endDate);
        $rentalDays = max(1, (int) $interval->days);

        // Get seasonal multiplier
        $seasonalMultiplier = $this->getMultiplierForDateRange($vehicleId, $startDate, $endDate);

        // Calculate base vehicle cost with seasonal multiplier
        $effectiveRate = $baseRate * $seasonalMultiplier;
        $baseVehicleCost = $effectiveRate * $rentalDays;

        // Calculate chauffeur cost (if applicable)
        $chauffeurCost = 0.0;
        if ($applyChauffeur) {
            $chauffeurHourlyRate = 15.0; // Standard chauffeur rate
            $chauffeurHours = $rentalDays * 8; // Assume 8-hour days
            $chauffeurCost = $chauffeurHourlyRate * $chauffeurHours;
        }

        // Calculate service fees (5% of base vehicle cost)
        $serviceFees = $baseVehicleCost * 0.05;

        // Calculate insurance fees ($5 per day)
        $insuranceFees = 5.0 * $rentalDays;

        // Calculate total
        $totalPrice = $baseVehicleCost + $chauffeurCost + $serviceFees + $insuranceFees;

        return [
            'rental_days' => $rentalDays,
            'base_rate' => $baseRate,
            'seasonal_multiplier' => $seasonalMultiplier,
            'effective_rate' => $effectiveRate,
            'base_vehicle_cost' => round($baseVehicleCost, 2),
            'chauffeur_cost' => round($chauffeurCost, 2),
            'service_fees' => round($serviceFees, 2),
            'insurance_fees' => round($insuranceFees, 2),
            'total_price' => round($totalPrice, 2),
            'seasonal_adjustment_amount' => round($baseVehicleCost - ($baseRate * $rentalDays), 2),
        ];
    }

    /**
     * Get active seasonal rates for a vehicle
     *
     * @param int $vehicleId Vehicle ID
     * @return array List of active seasonal rates
     */
    public function getActiveSeasonalRates(int $vehicleId): array
    {
        $this->ensureTablesExist();

        $stmt = $this->pdo->prepare(
            'SELECT seasonal_rate_id, season_name, season_type, start_date, end_date, base_rate_multiplier, description 
             FROM Vehicle_Seasonal_Rates 
             WHERE vehicle_id = :vehicle_id AND is_active = 1 
             ORDER BY start_date ASC'
        );
        $stmt->execute(['vehicle_id' => $vehicleId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Check if a date is within a seasonal peak period
     *
     * @param int $vehicleId Vehicle ID
     * @param DateTime $date Date to check
     * @return bool True if date is in a peak season
     */
    public function isDateInPeakSeason(int $vehicleId, DateTime $date): bool
    {
        $this->ensureTablesExist();

        $dateStr = $date->format('Y-m-d');
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM Vehicle_Seasonal_Rates 
             WHERE vehicle_id = :vehicle_id 
             AND is_active = 1 
             AND season_type = :season_type 
             AND start_date <= :date 
             AND end_date >= :date'
        );
        $stmt->execute([
            'vehicle_id' => $vehicleId,
            'season_type' => 'Peak',
            'date' => $dateStr,
        ]);

        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * Get pricing summary for a rental period
     *
     * @param int $vehicleId Vehicle ID
     * @param float $baseRate Base daily rate
     * @param DateTime $startDate Rental start date
     * @param DateTime $endDate Rental end date
     * @return array Detailed pricing summary
     */
    public function getPricingSummary(
        int $vehicleId,
        float $baseRate,
        DateTime $startDate,
        DateTime $endDate
    ): array {
        $costBreakdown = $this->calculateRentalCost($vehicleId, $baseRate, $startDate, $endDate, false);
        $costBreakdownWithChauffeur = $this->calculateRentalCost($vehicleId, $baseRate, $startDate, $endDate, true);

        $seasonalRates = $this->getActiveSeasonalRates($vehicleId);

        // Find applicable seasonal rates for this period
        $applicableSeasons = [];
        foreach ($seasonalRates as $rate) {
            $rateStart = new DateTime($rate['start_date']);
            $rateEnd = new DateTime($rate['end_date']);
            $rateEnd->modify('+1 day');

            if (($startDate < $rateEnd) && ($endDate > $rateStart)) {
                $applicableSeasons[] = [
                    'season_name' => $rate['season_name'],
                    'season_type' => $rate['season_type'],
                    'multiplier' => (float) $rate['base_rate_multiplier'],
                    'period_overlap_start' => max($startDate->format('Y-m-d'), $rate['start_date']),
                    'period_overlap_end' => min($endDate->format('Y-m-d'), date('Y-m-d', strtotime($rate['end_date'] . ' +1 day') - 1)),
                ];
            }
        }

        return [
            'base_pricing' => $costBreakdown,
            'with_chauffeur' => $costBreakdownWithChauffeur,
            'applicable_seasons' => $applicableSeasons,
            'price_increase_percentage' => $costBreakdown['seasonal_multiplier'] > 1.0
                ? round((($costBreakdown['seasonal_multiplier'] - 1.0) * 100), 1)
                : 0.0,
        ];
    }
}

// Make service available globally if needed
if (!function_exists('getSeasonalPricingEngine')) {
    function getSeasonalPricingEngine(PDO $pdo): SeasonalPricingEngine
    {
        static $engine = null;
        if ($engine === null) {
            $engine = new SeasonalPricingEngine($pdo);
        }
        return $engine;
    }
}
?>
