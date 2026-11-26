<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../src/DeltaService.php';

final class DeltaServiceTest extends TestCase
{
    private \PDO $pdo;
    private \App\DeltaService $deltaService;
    private int $campaignId;
    private int $agentId;
    private int $currentImportId;

    protected function setUp(): void
    {
        $this->pdo = new \PDO('sqlite::memory:');
        $this->pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(\PDO::ATTR_DEFAULT_FETCH_MODE, \PDO::FETCH_ASSOC);

        $this->createTables();
        $this->seedData();

        $this->deltaService = new \App\DeltaService($this->pdo);
    }

    private function createTables(): void
    {
        $this->pdo->exec("CREATE TABLE campaigns (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            code VARCHAR(50) NOT NULL UNIQUE,
            name VARCHAR(150) NOT NULL,
            expected_filter VARCHAR(100) NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'active'
        )");

        $this->pdo->exec("CREATE TABLE agents (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            matricule VARCHAR(50) NOT NULL UNIQUE,
            full_name VARCHAR(190) NOT NULL,
            normalized_name VARCHAR(190) NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'active',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )");

        $this->pdo->exec("CREATE TABLE imports (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            campaign_id INTEGER NOT NULL,
            uploaded_by INTEGER NOT NULL,
            original_filename VARCHAR(255) NOT NULL,
            file_hash CHAR(64) NOT NULL,
            source_filter VARCHAR(255) NULL,
            period_start DATE NOT NULL,
            period_end DATE NOT NULL,
            sheet_name VARCHAR(100) NOT NULL DEFAULT 'Recap Mois',
            status VARCHAR(20) NOT NULL DEFAULT 'validated',
            total_agents INTEGER NOT NULL DEFAULT 0,
            imported_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (campaign_id) REFERENCES campaigns(id)
        )");

        $this->pdo->exec("CREATE TABLE reporting_rows (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            import_id INTEGER NOT NULL,
            agent_id INTEGER NOT NULL,
            panne DECIMAL(14,3) DEFAULT 0,
            heures_briefs DECIMAL(14,3) DEFAULT 0,
            heures_prod DECIMAL(14,3) DEFAULT 0,
            cu DECIMAL(16,3) DEFAULT 0,
            cu_plus DECIMAL(16,3) DEFAULT 0,
            dp DECIMAL(16,3) DEFAULT 0,
            pa DECIMAL(16,3) DEFAULT 0,
            ind_dp DECIMAL(16,3) DEFAULT 0,
            don_en_ligne DECIMAL(16,3) DEFAULT 0,
            pa_en_ligne DECIMAL(16,3) DEFAULT 0,
            refus DECIMAL(16,3) DEFAULT 0,
            rac DECIMAL(16,3) DEFAULT 0,
            mt_don DECIMAL(18,3) DEFAULT 0,
            mt_pa DECIMAL(18,3) DEFAULT 0,
            source_agent_name VARCHAR(190) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (import_id) REFERENCES imports(id) ON DELETE CASCADE,
            FOREIGN KEY (agent_id) REFERENCES agents(id),
            UNIQUE (import_id, agent_id)
        )");

        $this->pdo->exec("CREATE TABLE reporting_deltas (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            campaign_id INTEGER NOT NULL,
            agent_id INTEGER NOT NULL,
            date_debut DATE NOT NULL,
            date_fin DATE NOT NULL,
            import_source_id INTEGER NOT NULL,
            import_previous_id INTEGER NULL,
            cu DECIMAL(16,3) NOT NULL DEFAULT 0,
            heures_prod DECIMAL(14,3) NOT NULL DEFAULT 0,
            heures_briefs DECIMAL(14,3) NOT NULL DEFAULT 0,
            panne DECIMAL(14,3) NOT NULL DEFAULT 0,
            cu_plus DECIMAL(16,3) NOT NULL DEFAULT 0,
            dp DECIMAL(16,3) NOT NULL DEFAULT 0,
            pa DECIMAL(16,3) NOT NULL DEFAULT 0,
            ind_dp DECIMAL(16,3) NOT NULL DEFAULT 0,
            don_en_ligne DECIMAL(16,3) NOT NULL DEFAULT 0,
            pa_en_ligne DECIMAL(16,3) NOT NULL DEFAULT 0,
            refus DECIMAL(16,3) NOT NULL DEFAULT 0,
            rac DECIMAL(16,3) NOT NULL DEFAULT 0,
            mt_don DECIMAL(18,3) NOT NULL DEFAULT 0,
            mt_pa DECIMAL(18,3) NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE (campaign_id, agent_id, date_debut, date_fin, import_source_id),
            FOREIGN KEY (campaign_id) REFERENCES campaigns(id),
            FOREIGN KEY (agent_id) REFERENCES agents(id),
            FOREIGN KEY (import_source_id) REFERENCES imports(id),
            FOREIGN KEY (import_previous_id) REFERENCES imports(id)
        )");
    }

    private function seedData(): void
    {
        $stmt = $this->pdo->prepare("INSERT INTO campaigns (code, name, expected_filter, status) VALUES (?, ?, ?, ?)");
        $stmt->execute(['C1_UNA_MED', 'Campagne C1_UNA_MED', 'C1_UNA_MED', 'active']);
        $this->campaignId = (int)$this->pdo->lastInsertId();

        $stmt = $this->pdo->prepare("INSERT INTO agents (matricule, full_name, normalized_name, status) VALUES (?, ?, ?, ?)");
        $stmt->execute(['A001', 'Jean Dupont', 'jean dupont', 'active']);
        $this->agentId = (int)$this->pdo->lastInsertId();

        $this->pdo->exec("CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, username VARCHAR(100), email VARCHAR(190), password_hash VARCHAR(255), role VARCHAR(20), status VARCHAR(20))");
        $this->pdo->exec("INSERT INTO users (username, email, password_hash, role, status) VALUES ('admin', 'admin@test.com', 'hash', 'admin', 'active')");

        $stmt = $this->pdo->prepare(
            "INSERT INTO imports (campaign_id, uploaded_by, original_filename, file_hash, source_filter, period_start, period_end, sheet_name, status, total_agents, imported_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->execute([$this->campaignId, 1, 'prev.xlsx', 'hash1', 'C1_UNA_MED', '2026-11-01', '2026-11-10', 'Recap Mois', 'validated', 1, '2026-11-11 00:00:00']);
        $previousImportId = (int)$this->pdo->lastInsertId();

        $stmt = $this->pdo->prepare(
            "INSERT INTO reporting_rows (import_id, agent_id, source_agent_name, panne, heures_briefs, heures_prod, cu, cu_plus, dp, pa, ind_dp, don_en_ligne, pa_en_ligne, refus, rac, mt_don, mt_pa)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->execute([$previousImportId, $this->agentId, 'Jean Dupont', 10, 5, 100, 50, 5, 2, 3, 1, 10, 5, 2, 1, 5000, 2000]);

        $stmt = $this->pdo->prepare(
            "INSERT INTO imports (campaign_id, uploaded_by, original_filename, file_hash, source_filter, period_start, period_end, sheet_name, status, total_agents, imported_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->execute([$this->campaignId, 1, 'curr.xlsx', 'hash2', 'C1_UNA_MED', '2026-11-11', '2026-11-20', 'Recap Mois', 'validated', 1, '2026-11-21 00:00:00']);
        $this->currentImportId = (int)$this->pdo->lastInsertId();

        $stmt = $this->pdo->prepare(
            "INSERT INTO reporting_rows (import_id, agent_id, source_agent_name, panne, heures_briefs, heures_prod, cu, cu_plus, dp, pa, ind_dp, don_en_ligne, pa_en_ligne, refus, rac, mt_don, mt_pa)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->execute([$this->currentImportId, $this->agentId, 'Jean Dupont', 15, 8, 150, 80, 8, 4, 6, 2, 20, 10, 4, 2, 8000, 3000]);
    }

    public function testCalculateDeltasForAgent(): void
    {
        $count = $this->deltaService->calculateDeltasForAgent(
            $this->campaignId,
            $this->agentId,
            $this->currentImportId,
            $this->getPreviousImportId()
        );

        $this->assertSame(1, $count);

        $stmt = $this->pdo->prepare("SELECT * FROM reporting_deltas WHERE agent_id = ? AND import_source_id = ?");
        $stmt->execute([$this->agentId, $this->currentImportId]);
        $delta = $stmt->fetch();

        $this->assertNotFalse($delta);
        $this->assertSame(30, (int)$delta['cu']);
        $this->assertSame(50, (int)$delta['heures_prod']);
        $this->assertSame(5, (int)$delta['panne']);
        $this->assertSame(3000, (int)$delta['mt_don']);
    }

    public function testCalculateDeltasWithoutPreviousImport(): void
    {
        $count = $this->deltaService->calculateDeltasForAgent(
            $this->campaignId,
            $this->agentId,
            $this->currentImportId,
            null
        );

        $this->assertSame(1, $count);

        $stmt = $this->pdo->prepare("SELECT * FROM reporting_deltas WHERE agent_id = ? AND import_source_id = ?");
        $stmt->execute([$this->agentId, $this->currentImportId]);
        $delta = $stmt->fetch();

        $this->assertNotFalse($delta);
        $this->assertSame(80, (int)$delta['cu']);
    }

    public function testCalculateDeltasIncompatibleCampaign(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage("n'appartient pas");

        $this->deltaService->calculateDeltasForAgent(
            999,
            $this->agentId,
            $this->currentImportId,
            $this->getPreviousImportId()
        );
    }

    public function testGetDeltasForAgent(): void
    {
        $this->deltaService->calculateDeltasForAgent(
            $this->campaignId,
            $this->agentId,
            $this->currentImportId,
            $this->getPreviousImportId()
        );

        $deltas = $this->deltaService->getDeltasForAgent($this->campaignId, $this->agentId);
        $this->assertCount(1, $deltas);
        $this->assertSame('C1_UNA_MED', $deltas[0]['campaign_code']);
    }

    private function getPreviousImportId(): int
    {
        $stmt = $this->pdo->prepare("SELECT id FROM imports WHERE period_end = ? LIMIT 1");
        $stmt->execute(['2026-11-10']);
        return (int)$stmt->fetchColumn();
    }
}
