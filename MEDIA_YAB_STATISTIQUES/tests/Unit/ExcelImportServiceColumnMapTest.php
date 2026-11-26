<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../src/ExcelImportService.php';

final class ExcelImportServiceColumnMapTest extends TestCase {
    /**
     * Vérifie que la normalisation des noms de colonnes Excel correspond aux clés de la map.
     */
    public function testColumnNormalization(): void {
        $reflection = new ReflectionClass('ExcelImportService');
        $method = $reflection->getMethod('norm');
        $method->setAccessible(true);

        $testCases = [
            'heures de panne' => 'heures de panne',
            'HEURES DE PANNE' => 'heures de panne',
            'Heures De Panne' => 'heures de panne',
            'cu+' => 'cu+',
            'cu/h' => 'cu/h',
            'tx de del' => 'tx de del',
            'tx de courrier' => 'tx de courrier',
            'rac/h' => 'rac/h',
            'don moyen' => 'don moyen',
            '  double  espace  ' => 'double espace',
            'Étape' => 'etape',
            'À propos' => 'a propos',
        ];

        foreach ($testCases as $input => $expected) {
            $result = $method->invoke(new ExcelImportService($this->createMockPDO()), $input);
            $this->assertSame($expected, $result, "Normalization failed for: '$input'");
        }
    }

    /**
     * Vérifie que la map contient toutes les colonnes attendues (23 colonnes).
     */
    public function testMapContainsAllExpectedColumns(): void {
        $reflection = new ReflectionClass('ExcelImportService');
        $map = $reflection->getReflectionConstant('MAP');
        $columns = $map->getValue();

        $this->assertCount(23, $columns);
        $this->assertArrayHasKey('heures de panne', $columns);
        $this->assertArrayHasKey('heures de briefs', $columns);
        $this->assertArrayHasKey('heures de prod', $columns);
        $this->assertArrayHasKey('cu', $columns);
        $this->assertArrayHasKey('cu+', $columns);
        $this->assertArrayHasKey('dp', $columns);
        $this->assertArrayHasKey('pa', $columns);
        $this->assertArrayHasKey('ind dp', $columns);
        $this->assertArrayHasKey('don en ligne', $columns);
        $this->assertArrayHasKey('pa en ligne', $columns);
        $this->assertArrayHasKey('refus', $columns);
        $this->assertArrayHasKey('rac', $columns);
        $this->assertArrayHasKey('mt don', $columns);
        $this->assertArrayHasKey('mt pa', $columns);
        $this->assertArrayHasKey('cu/h', $columns);
        $this->assertArrayHasKey('tx promesse', $columns);
        $this->assertArrayHasKey('tx de del', $columns);
        $this->assertArrayHasKey('tx de courrier', $columns);
        $this->assertArrayHasKey('tx pa', $columns);
        $this->assertArrayHasKey('tx pa en ligne', $columns);
        $this->assertArrayHasKey('rac/h', $columns);
        $this->assertArrayHasKey('don moyen', $columns);
        $this->assertArrayHasKey('pa moyen', $columns);
    }

    /**
     * Vérifie que les clés de la map correspondent aux noms de colonnes de la base de données.
     */
    public function testMapValuesMatchDatabaseColumns(): void {
        $reflection = new ReflectionClass('ExcelImportService');
        $map = $reflection->getReflectionConstant('MAP');
        $columns = $map->getValue();

        $expectedDbColumns = [
            'panne', 'heures_briefs', 'heures_prod', 'cu', 'cu_plus',
            'dp', 'pa', 'ind_dp', 'don_en_ligne', 'pa_en_ligne',
            'refus', 'rac', 'mt_don', 'mt_pa', 'cu_h',
            'tx_promesse', 'tx_del', 'tx_courrier', 'tx_pa',
            'tx_pa_en_ligne', 'rac_h', 'don_moyen', 'pa_moyen',
        ];

        $this->assertSame($expectedDbColumns, array_values($columns));
    }

    private function createMockPDO(): PDO {
        return new PDO('sqlite::memory:');
    }
}