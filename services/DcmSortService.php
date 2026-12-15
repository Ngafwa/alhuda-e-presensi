<?php
declare(strict_types=1);

/**
 * Implementasi Algoritma SPK DCMSort (Deck of Cards Method for Sorting)
 *
 * Referensi Ilmiah:
 * - Liang, Y., Qin, J., & Ishizaka, A. (2025). Assessment of digital economy development
 *   with the new multicriteria sorting method: DCMSort. Omega, 132, 103224.
 * - Figueira, J., & Roy, B. (2002). Determining the weights of criteria in the ELECTRE type
 *   methods with a revised Simos' procedure. EJOR, 139(2), 317-326.
 * - Corrente, S., Figueira, J. R., & Greco, S. (2021). Pairwise comparison tables within
 *   the deck of cards method in multiple criteria decision aiding. EJOR, 291(2), 738-756.
 *
 * Mengklasifikasikan peserta didik ke dalam 3 kelas terurut:
 *   Cl1 (Disiplin Baik) < Cl2 (Prioritas Sedang) < Cl3 (Prioritas Tinggi)
 */
class DcmSortService
{
    public const RATIO_Z = 3.0;

    private static function round4(float $value): float
    {
        return round($value, 4);
    }

    /**
     * Spesifikasi kartu kriteria & level referensi DCMSort:
     * Urutan peringkat kepentingan (Deck of Cards):
     *   R1: C4 (Jumlah Izin & Sakit)   -- e1 = 0 kartu kosong
     *   R2: C3 (Persentase Kehadiran)  -- e2 = 0 kartu kosong
     *   R3: C2 (Jumlah Terlambat)      -- e3 = 1 kartu kosong
     *   R4: C1 (Jumlah Alpha)
     * Dengan z = 3 -> e = 4, u = (3 - 1)/4 = 0.5, k = [1.0, 1.5, 2.0, 3.0], sum(k) = 7.5
     * Bobot normalisasi w = [0.4000, 0.2667, 0.2000, 0.1333] untuk [C1, C2, C3, C4].
     */
    private static function getRawCriteriaSpecs(): array
    {
        return [
            [
                'code' => 'C1',
                'name' => 'Jumlah Alpha',
                'unit' => 'kali',
                'type' => 'BENEFIT',
                'rankOrder' => 4,
                'blankCardsAfterRank' => null,
                'levels' => [
                    ['rawValue' => 0.0, 'label' => '0 kali', 'blankCardsAfter' => 0],
                    ['rawValue' => 1.0, 'label' => '1 kali', 'blankCardsAfter' => 1],
                    ['rawValue' => 2.0, 'label' => '2 kali', 'blankCardsAfter' => 2],
                    ['rawValue' => 3.0, 'label' => '3 kali', 'blankCardsAfter' => 1],
                    ['rawValue' => 5.0, 'label' => '>= 5 kali', 'blankCardsAfter' => null],
                ],
            ],
            [
                'code' => 'C2',
                'name' => 'Jumlah Terlambat',
                'unit' => 'kali',
                'type' => 'BENEFIT',
                'rankOrder' => 3,
                'blankCardsAfterRank' => 1,
                'levels' => [
                    ['rawValue' => 0.0, 'label' => '0 kali', 'blankCardsAfter' => 0],
                    ['rawValue' => 1.0, 'label' => '1 kali', 'blankCardsAfter' => 1],
                    ['rawValue' => 2.0, 'label' => '2 kali', 'blankCardsAfter' => 1],
                    ['rawValue' => 4.0, 'label' => '4 kali', 'blankCardsAfter' => 1],
                    ['rawValue' => 6.0, 'label' => '>= 6 kali', 'blankCardsAfter' => null],
                ],
            ],
            [
                'code' => 'C3',
                'name' => 'Persentase Kehadiran',
                'unit' => '%',
                'type' => 'COST',
                'rankOrder' => 2,
                'blankCardsAfterRank' => 0,
                'levels' => [
                    ['rawValue' => 100.0, 'label' => '100%', 'blankCardsAfter' => 0],
                    ['rawValue' => 90.0, 'label' => '90%', 'blankCardsAfter' => 1],
                    ['rawValue' => 80.0, 'label' => '80%', 'blankCardsAfter' => 2],
                    ['rawValue' => 70.0, 'label' => '70%', 'blankCardsAfter' => 1],
                    ['rawValue' => 60.0, 'label' => '<= 60%', 'blankCardsAfter' => null],
                ],
            ],
            [
                'code' => 'C4',
                'name' => 'Jumlah Izin & Sakit',
                'unit' => 'kali',
                'type' => 'BENEFIT',
                'rankOrder' => 1,
                'blankCardsAfterRank' => 0,
                'levels' => [
                    ['rawValue' => 0.0, 'label' => '0 kali', 'blankCardsAfter' => 0],
                    ['rawValue' => 1.0, 'label' => '1 kali', 'blankCardsAfter' => 0],
                    ['rawValue' => 2.0, 'label' => '2 kali', 'blankCardsAfter' => 1],
                    ['rawValue' => 4.0, 'label' => '4 kali', 'blankCardsAfter' => 1],
                    ['rawValue' => 6.0, 'label' => '>= 6 kali', 'blankCardsAfter' => null],
                ],
            ],
        ];
    }

    private static function buildReferenceLevels(array $levels): array
    {
        $totalSteps = 0;
        $count = count($levels);
        for ($i = 0; $i < $count - 1; $i++) {
            $totalSteps += ((int) ($levels[$i]['blankCardsAfter'] ?? 0)) + 1;
        }
        $alpha = $totalSteps > 0 ? 1.0 / $totalSteps : 1.0;

        $cumulative = 0;
        $result = [];
        foreach ($levels as $idx => $lvl) {
            if ($idx === 0) {
                $utility = 0.0;
            } elseif ($idx === $count - 1) {
                $utility = 1.0;
            } else {
                $utility = $cumulative * $alpha;
            }

            if ($idx < $count - 1) {
                $cumulative += ((int) ($lvl['blankCardsAfter'] ?? 0)) + 1;
            }

            $result[] = [
                'rawValue' => (float) $lvl['rawValue'],
                'label' => $lvl['label'],
                'blankCardsAfter' => $lvl['blankCardsAfter'],
                'marginalUtility' => self::round4($utility),
            ];
        }

        return $result;
    }

    public static function buildCriteriaModel(): array
    {
        $specs = self::getRawCriteriaSpecs();
        $byRank = $specs;
        usort($byRank, static fn(array $a, array $b): int => $a['rankOrder'] <=> $b['rankOrder']);

        $totalWeightSteps = 0;
        $count = count($byRank);
        for ($i = 0; $i < $count - 1; $i++) {
            $totalWeightSteps += ((int) ($byRank[$i]['blankCardsAfterRank'] ?? 0)) + 1;
        }

        $unitIntervalU = (self::RATIO_Z - 1.0) / $totalWeightSteps;
        $kByCode = [];
        $cumSteps = 0;

        for ($i = 0; $i < $count; $i++) {
            $kVal = $i === 0 ? 1.0 : 1.0 + ($unitIntervalU * $cumSteps);
            $kByCode[$byRank[$i]['code']] = $kVal;
            if ($i < $count - 1) {
                $cumSteps += ((int) ($byRank[$i]['blankCardsAfterRank'] ?? 0)) + 1;
            }
        }

        $sumK = array_sum($kByCode);
        $criteria = [];
        foreach ($specs as $spec) {
            $kVal = $kByCode[$spec['code']] ?? 1.0;
            $criteria[] = [
                'code' => $spec['code'],
                'name' => $spec['name'],
                'unit' => $spec['unit'],
                'type' => $spec['type'],
                'rankOrder' => $spec['rankOrder'],
                'blankCardsAfterRank' => $spec['blankCardsAfterRank'],
                'nonNormalizedWeight' => self::round4($kVal),
                'exactWeight' => $kVal / $sumK,
                'weight' => self::round4($kVal / $sumK),
                'referenceLevels' => self::buildReferenceLevels($spec['levels']),
            ];
        }

        return [
            'ratioZ' => self::RATIO_Z,
            'totalWeightSteps' => $totalWeightSteps,
            'unitIntervalU' => self::round4($unitIntervalU),
            'criteria' => $criteria,
        ];
    }

    /**
     * Interpolasi linear utilitas marginal u_j(g_j(a)) di antara dua level referensi.
     */
    public static function computeMarginalUtility(array $criterion, float $rawValue): float
    {
        $levels = $criterion['referenceLevels'];
        $first = $levels[0];
        $last = $levels[count($levels) - 1];

        if ($criterion['type'] === 'BENEFIT') {
            if ($rawValue <= $first['rawValue']) {
                return (float) $first['marginalUtility'];
            }
            if ($rawValue >= $last['rawValue']) {
                return (float) $last['marginalUtility'];
            }
            for ($i = 0; $i < count($levels) - 1; $i++) {
                $a = $levels[$i];
                $b = $levels[$i + 1];
                if ($rawValue >= $a['rawValue'] && $rawValue <= $b['rawValue']) {
                    $span = $b['rawValue'] - $a['rawValue'];
                    $frac = $span > 0 ? ($rawValue - $a['rawValue']) / $span : 0.0;
                    return $a['marginalUtility'] + $frac * ($b['marginalUtility'] - $a['marginalUtility']);
                }
            }
            return (float) $last['marginalUtility'];
        }

        // Kriteria COST: semakin rendah persentase kehadiran, semakin tinggi urgensi (u mendekati 1)
        if ($rawValue >= $first['rawValue']) {
            return (float) $first['marginalUtility'];
        }
        if ($rawValue <= $last['rawValue']) {
            return (float) $last['marginalUtility'];
        }
        for ($i = 0; $i < count($levels) - 1; $i++) {
            $a = $levels[$i];
            $b = $levels[$i + 1];
            if ($rawValue <= $a['rawValue'] && $rawValue >= $b['rawValue']) {
                $span = $a['rawValue'] - $b['rawValue'];
                $frac = $span > 0 ? ($a['rawValue'] - $rawValue) / $span : 0.0;
                return $a['marginalUtility'] + $frac * ($b['marginalUtility'] - $a['marginalUtility']);
            }
        }
        return (float) $last['marginalUtility'];
    }

    private static function evaluateVector(array $criteria, array $raw): array
    {
        $u1 = self::computeMarginalUtility($criteria[0], (float) $raw['c1']);
        $u2 = self::computeMarginalUtility($criteria[1], (float) $raw['c2']);
        $u3 = self::computeMarginalUtility($criteria[2], (float) $raw['c3']);
        $u4 = self::computeMarginalUtility($criteria[3], (float) $raw['c4']);

        $w1 = $criteria[0]['exactWeight'] * $u1;
        $w2 = $criteria[1]['exactWeight'] * $u2;
        $w3 = $criteria[2]['exactWeight'] * $u3;
        $w4 = $criteria[3]['exactWeight'] * $u4;

        $globalUtility = $w1 + $w2 + $w3 + $w4;

        return [
            'marginalUtilities' => [
                'c1' => self::round4($u1),
                'c2' => self::round4($u2),
                'c3' => self::round4($u3),
                'c4' => self::round4($u4),
            ],
            'weightedUtilities' => [
                'c1' => self::round4($w1),
                'c2' => self::round4($w2),
                'c3' => self::round4($w3),
                'c4' => self::round4($w4),
            ],
            'globalUtility' => self::round4($globalUtility),
        ];
    }

    public static function buildLimitingProfiles(array $criteria): array
    {
        $rawProfiles = [
            [
                'code' => 'b0',
                'label' => 'Batas Bawah Cl1 (Disiplin Ideal)',
                'rawValues' => ['c1' => 0, 'c2' => 0, 'c3' => 100, 'c4' => 0],
            ],
            [
                'code' => 'b1',
                'label' => 'Batas Cl1 (Disiplin Baik) / Cl2 (Prioritas Sedang)',
                'rawValues' => ['c1' => 1, 'c2' => 2, 'c3' => 85, 'c4' => 2],
            ],
            [
                'code' => 'b2',
                'label' => 'Batas Cl2 (Prioritas Sedang) / Cl3 (Prioritas Tinggi)',
                'rawValues' => ['c1' => 3, 'c2' => 2, 'c3' => 75, 'c4' => 2],
            ],
            [
                'code' => 'b3',
                'label' => 'Batas Atas Cl3 (Kondisi Kritis Maksimum)',
                'rawValues' => ['c1' => 5, 'c2' => 6, 'c3' => 60, 'c4' => 6],
            ],
        ];

        $profiles = [];
        foreach ($rawProfiles as $p) {
            $eval = self::evaluateVector($criteria, $p['rawValues']);
            $profiles[] = [
                'code' => $p['code'],
                'label' => $p['label'],
                'rawValues' => $p['rawValues'],
                'marginalUtilities' => $eval['marginalUtilities'],
                'globalUtility' => $eval['globalUtility'],
            ];
        }

        return $profiles;
    }

    public static function classifyPriority(float $globalUtility, float $b1, float $b2): array
    {
        if ($globalUtility >= $b2) {
            return [
                'classCode' => 'Cl3',
                'category' => 'PRIORITAS_TINGGI',
                'categoryLabel' => 'Prioritas Tinggi (Cl3)',
                'recommendation' => 'Panggil orang tua/wali, lakukan konseling intensif bersama Guru BK dan Waka Kesiswaan.',
            ];
        }
        if ($globalUtility >= $b1) {
            return [
                'classCode' => 'Cl2',
                'category' => 'PRIORITAS_SEDANG',
                'categoryLabel' => 'Prioritas Sedang (Cl2)',
                'recommendation' => 'Berikan pembinaan wali kelas, teguran lisan, dan pemantauan kehadiran pekan berjalan.',
            ];
        }
        return [
            'classCode' => 'Cl1',
            'category' => 'DISIPLIN_BAIK',
            'categoryLabel' => 'Disiplin Baik (Cl1)',
            'recommendation' => 'Pertahankan kedisiplinan kehadiran dan berikan apresiasi berkala.',
        ];
    }

    /**
     * Mengevaluasi daftar siswa dari hasil query MySQL dan mengurutkan prioritas pembinaan.
     *
     * @param array<int, array<string, mixed>> $students
     * @return array<string, mixed>
     */
    public static function evaluate(array $students): array
    {
        $model = self::buildCriteriaModel();
        $criteria = $model['criteria'];
        $limitingProfiles = self::buildLimitingProfiles($criteria);

        $b0 = (float) $limitingProfiles[0]['globalUtility'];
        $b1 = (float) $limitingProfiles[1]['globalUtility'];
        $b2 = (float) $limitingProfiles[2]['globalUtility'];
        $b3 = (float) $limitingProfiles[3]['globalUtility'];

        $criteriaPublic = array_map(static function (array $c): array {
            unset($c['exactWeight']);
            return $c;
        }, $criteria);

        $evaluated = [];
        foreach ($students as $item) {
            $totalSessions = (int) ($item['totalSessions'] ?? 0);
            $hadirCount = (int) ($item['hadirCount'] ?? 0);
            $terlambatCount = (int) ($item['terlambatCount'] ?? 0);
            $izinCount = (int) ($item['izinCount'] ?? 0);
            $sakitCount = (int) ($item['sakitCount'] ?? 0);
            $alphaCount = (int) ($item['alphaCount'] ?? 0);
            $izinSakitCount = $izinCount + $sakitCount;

            $attendanceRate = $totalSessions > 0
                ? round((($hadirCount + $terlambatCount) / $totalSessions) * 100, 1)
                : 0.0;

            $rawMetrics = [
                'c1' => $alphaCount,
                'c2' => $terlambatCount,
                'c3' => $attendanceRate,
                'c4' => $izinSakitCount,
            ];

            $calc = self::evaluateVector($criteria, $rawMetrics);
            $cls = self::classifyPriority($calc['globalUtility'], $b1, $b2);

            $evaluated[] = array_merge([
                'rank' => 0,
                'studentId' => (int) $item['studentId'],
                'fullName' => (string) $item['fullName'],
                'nis' => (string) $item['nis'],
                'classId' => (int) $item['classId'],
                'className' => (string) $item['className'],
                'totalSessions' => $totalSessions,
                'hadirCount' => $hadirCount,
                'terlambatCount' => $terlambatCount,
                'izinSakitCount' => $izinSakitCount,
                'alphaCount' => $alphaCount,
                'attendanceRate' => $attendanceRate,
                'rawMetrics' => $rawMetrics,
                'marginalUtilities' => $calc['marginalUtilities'],
                'weightedUtilities' => $calc['weightedUtilities'],
                'globalUtility' => $calc['globalUtility'],
            ], $cls);
        }

        usort($evaluated, static function (array $a, array $b): int {
            if ($b['globalUtility'] !== $a['globalUtility']) {
                return $b['globalUtility'] <=> $a['globalUtility'];
            }
            if ($b['alphaCount'] !== $a['alphaCount']) {
                return $b['alphaCount'] <=> $a['alphaCount'];
            }
            if ($b['terlambatCount'] !== $a['terlambatCount']) {
                return $b['terlambatCount'] <=> $a['terlambatCount'];
            }
            return strcmp($a['fullName'], $b['fullName']);
        });

        $high = 0;
        $medium = 0;
        $good = 0;
        foreach ($evaluated as $idx => &$row) {
            $row['rank'] = $idx + 1;
            if ($row['category'] === 'PRIORITAS_TINGGI') {
                $high++;
            } elseif ($row['category'] === 'PRIORITAS_SEDANG') {
                $medium++;
            } else {
                $good++;
            }
        }
        unset($row);

        return [
            'methodName' => 'DCMSort',
            'ratioZ' => $model['ratioZ'],
            'unitIntervalU' => $model['unitIntervalU'],
            'totalWeightSteps' => $model['totalWeightSteps'],
            'criteria' => $criteriaPublic,
            'limitingProfiles' => $limitingProfiles,
            'thresholds' => [
                'b0' => $b0,
                'b1' => $b1,
                'b2' => $b2,
                'b3' => $b3,
            ],
            'totalEvaluated' => count($evaluated),
            'highPriorityCount' => $high,
            'mediumPriorityCount' => $medium,
            'goodDisciplineCount' => $good,
            'rankings' => $evaluated,
        ];
    }
}
