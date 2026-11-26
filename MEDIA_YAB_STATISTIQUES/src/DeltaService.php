<?php
declare(strict_types=1);

namespace App;

use PDO;
use RuntimeException;

final class DeltaService {
    private const METRICS = [
        'panne', 'heures_briefs', 'heures_prod', 'cu', 'cu_plus',
        'dp', 'pa', 'ind_dp', 'don_en_ligne', 'pa_en_ligne',
        'refus', 'rac', 'mt_don', 'mt_pa',
    ];

    public function __construct(private PDO $pdo) {}

    public function calculateDeltasForAgent(int $campaignId, int $agentId, int $currentImportId, ?int $previousImportId): int {
        $current = $this->getImportRow($currentImportId, $agentId);
        if (!$current) {
            throw new RuntimeException('Aucune ligne trouvée pour l\'import courant.');
        }

        $previous = $previousImportId ? $this->getImportRow($previousImportId, $agentId) : null;

        $currentCampaign = $this->getImportCampaignId($currentImportId);
        if ($currentCampaign !== $campaignId) {
            throw new RuntimeException('L\'import courant n\'appartient pas à la campagne spécifiée.');
        }

        if ($previous) {
            $previousCampaign = $this->getImportCampaignId($previousImportId);
            if ($previousCampaign !== $campaignId) {
                throw new RuntimeException('L\'import précédent n\'appartient pas à la même campagne.');
            }

            $currentPeriod = $this->getImportPeriod($currentImportId);
            $previousPeriod = $this->getImportPeriod($previousImportId);

            if ($currentPeriod['period_start'] <= $previousPeriod['period_end']) {
                throw new RuntimeException('Les périodes des deux imports se chevauchent.');
            }
        }

        $this->pdo->beginTransaction();
        try {
            $inserted = 0;
            $period = $this->getImportPeriod($currentImportId);

            $deltaValues = [
                'campaign_id' => $campaignId,
                'agent_id' => $agentId,
                'date_debut' => $period['period_start'],
                'date_fin' => $period['period_end'],
                'import_source_id' => $currentImportId,
                'import_previous_id' => $previousImportId,
            ];

            foreach (self::METRICS as $metric) {
                $currentValue = (float)($current[$metric] ?? 0);
                $previousValue = $previous ? (float)($previous[$metric] ?? 0) : 0;
                $deltaValues[$metric] = $currentValue - $previousValue;
            }

            $this->deleteExistingDelta($campaignId, $agentId, $period['period_start'], $period['period_end'], $currentImportId);

            $columns = implode(', ', array_keys($deltaValues));
            $marks = implode(', ', array_fill(0, count($deltaValues), '?'));
            $sql = "INSERT INTO reporting_deltas ($columns) VALUES ($marks)";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(array_values($deltaValues));

            $inserted = 1;
            $this->pdo->commit();
            return $inserted;
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function calculateDeltasForImport(int $currentImportId): int {
        $currentImport = $this->getImport($currentImportId);
        if (!$currentImport) {
            throw new RuntimeException('Import introuvable.');
        }

        $prevStmt = $this->pdo->prepare(
            "SELECT i.id, i.period_start, i.period_end
             FROM imports i
             WHERE i.campaign_id = ?
               AND i.id <> ?
               AND i.period_end < ?
             ORDER BY i.period_end DESC
             LIMIT 1"
        );
        $prevStmt->execute([$currentImport['campaign_id'], $currentImportId, $currentImport['period_start']]);
        $previousImport = $prevStmt->fetch();

        $previousId = $previousImport ? (int)$previousImport['id'] : null;

        $rowsStmt = $this->pdo->prepare(
            "SELECT agent_id FROM reporting_rows WHERE import_id = ?"
        );
        $rowsStmt->execute([$currentImportId]);
        $agentIds = $rowsStmt->fetchAll(PDO::FETCH_COLUMN);

        $count = 0;
        foreach ($agentIds as $agentId) {
            try {
                $this->calculateDeltasForAgent(
                    (int)$currentImport['campaign_id'],
                    (int)$agentId,
                    $currentImportId,
                    $previousId
                );
                $count++;
            } catch (Throwable $e) {
                error_log('Delta calculation failed for agent ' . $agentId . ': ' . $e->getMessage());
            }
        }

        return $count;
    }

    private function getImportRow(int $importId, int $agentId): ?array {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM reporting_rows WHERE import_id = ? AND agent_id = ? LIMIT 1"
        );
        $stmt->execute([$importId, $agentId]);
        return $stmt->fetch() ?: null;
    }

    private function getImportCampaignId(int $importId): ?int {
        $stmt = $this->pdo->prepare("SELECT campaign_id FROM imports WHERE id = ? LIMIT 1");
        $stmt->execute([$importId]);
        $row = $stmt->fetch();
        return $row ? (int)$row['campaign_id'] : null;
    }

    private function getImportPeriod(int $importId): array {
        $stmt = $this->pdo->prepare("SELECT period_start, period_end FROM imports WHERE id = ? LIMIT 1");
        $stmt->execute([$importId]);
        $row = $stmt->fetch();
        if (!$row) {
            throw new RuntimeException('Import introuvable.');
        }
        return [
            'period_start' => $row['period_start'],
            'period_end' => $row['period_end'],
        ];
    }

    private function getImport(int $importId): ?array {
        $stmt = $this->pdo->prepare("SELECT * FROM imports WHERE id = ? LIMIT 1");
        $stmt->execute([$importId]);
        return $stmt->fetch() ?: null;
    }

    private function deleteExistingDelta(int $campaignId, int $agentId, string $dateDebut, string $dateFin, int $importSourceId): void {
        $stmt = $this->pdo->prepare(
            "DELETE FROM reporting_deltas
             WHERE campaign_id = ? AND agent_id = ? AND date_debut = ? AND date_fin = ? AND import_source_id = ?"
        );
        $stmt->execute([$campaignId, $agentId, $dateDebut, $dateFin, $importSourceId]);
    }

    public function getDeltasForAgent(int $campaignId, int $agentId): array {
        $stmt = $this->pdo->prepare(
            "SELECT d.*, c.code AS campaign_code
             FROM reporting_deltas d
             JOIN campaigns c ON d.campaign_id = c.id
             WHERE d.campaign_id = ? AND d.agent_id = ?
             ORDER BY d.date_debut ASC"
        );
        $stmt->execute([$campaignId, $agentId]);
        return $stmt->fetchAll();
    }
}