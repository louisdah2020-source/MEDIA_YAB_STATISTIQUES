<?php
declare(strict_types=1);

use PhpOffice\PhpSpreadsheet\IOFactory;

final class ExcelImportService {
    public function __construct(private PDO $pdo) {}

    private const MAP = [
        'heures de panne'=>'panne',
        'heures de briefs'=>'heures_briefs',
        'heures de prod'=>'heures_prod',
        'cu'=>'cu',
        'cu+'=>'cu_plus',
        'dp'=>'dp',
        'pa'=>'pa',
        'ind dp'=>'ind_dp',
        'don en ligne'=>'don_en_ligne',
        'pa en ligne'=>'pa_en_ligne',
        'refus'=>'refus',
        'rac'=>'rac',
        'mt don'=>'mt_don',
        'mt pa'=>'mt_pa',
        'cu/h'=>'cu_h',
        'tx promesse'=>'tx_promesse',
        'tx de del'=>'tx_del',
        'tx de courrier'=>'tx_courrier',
        'tx pa'=>'tx_pa',
        'tx pa en ligne'=>'tx_pa_en_ligne',
        'rac/h'=>'rac_h',
        'don moyen'=>'don_moyen',
        'pa moyen'=>'pa_moyen'
    ];

    private function norm(string $s): string {
        $s = mb_strtolower(trim($s), 'UTF-8');
        $s = strtr($s, ['é'=>'e','è'=>'e','ê'=>'e','à'=>'a','ù'=>'u','ô'=>'o','’'=>"'",'—'=>'-']);
        return preg_replace('/\s+/', ' ', $s);
    }

    public function preview(string $path, string $filename, array $campaign): array {
        $spreadsheet = IOFactory::load($path);
        if (!$spreadsheet->sheetNameExists('Recap Mois')) {
            throw new RuntimeException('Feuille « Recap Mois » introuvable.');
        }
        $sheet = $spreadsheet->getSheetByName('Recap Mois');
        $meta1 = (string)$sheet->getCell('A1')->getValue();
        $meta2 = (string)$sheet->getCell('A2')->getValue();

        if (!preg_match('/(\d{4})\/(\d{2})\/(\d{2}).*?(\d{4})\/(\d{2})\/(\d{2})/u', $meta1, $m)) {
            throw new RuntimeException('Impossible de lire les dates de la période dans A1.');
        }
        $start = "{$m[1]}-{$m[2]}-{$m[3]}";
        $end = "{$m[4]}-{$m[5]}-{$m[6]}";
        if ($end < $start) throw new RuntimeException('Période Excel incohérente.');

        preg_match('/Filtre:\s*campagnes\s*(.*?)\s*\|\s*Période:/iu', $meta2, $fm);
        $filter = trim($fm[1] ?? '');

        $headers = [];
        foreach ($sheet->getRowIterator(3,3) as $row) {
            foreach ($row->getCellIterator() as $cell) {
                $headers[$cell->getColumn()] = $this->norm((string)$cell->getValue());
            }
        }
        $agentCol = null; $metricCols = [];
        foreach ($headers as $col=>$header) {
            if ($header === 'ta') $agentCol = $col;
            if (isset(self::MAP[$header])) $metricCols[self::MAP[$header]] = $col;
        }
        if (!$agentCol || count($metricCols) < 20) {
            throw new RuntimeException('Structure des 24 colonnes non reconnue. Vérifiez la ligne 3.');
        }

        $agents = $this->pdo->query("SELECT id, matricule, full_name, normalized_name FROM agents WHERE status='active'")->fetchAll();
        $byName = [];
        foreach ($agents as $a) $byName[$this->norm($a['normalized_name'])] = $a;

        $rows=[]; $unmatched=[];
        for ($r=4; $r <= $sheet->getHighestDataRow(); $r++) {
            $name = trim((string)$sheet->getCell($agentCol.$r)->getFormattedValue());
            if ($name === '' || $this->norm($name) === 'total') continue;
            $key = $this->norm($name);
            if (!isset($byName[$key])) { $unmatched[]=$name; continue; }
            $data=['agent_id'=>(int)$byName[$key]['id'],'agent_name'=>$name];
            foreach ($metricCols as $field=>$col) {
                $v=$sheet->getCell($col.$r)->getCalculatedValue();
                $data[$field] = is_numeric($v) ? (float)$v : 0.0;
            }
            $rows[]=$data;
        }
        if (!$rows) throw new RuntimeException('Aucune ligne agent exploitable trouvée.');

        $expected = trim((string)($campaign['expected_filter'] ?? ''));
        $filterWarning = ($expected !== '' && stripos($filter,$expected) === false);

        return [
            'campaign_id'=>(int)$campaign['id'],
            'filename'=>$filename,
            'file_hash'=>hash_file('sha256',$path),
            'period_start'=>$start,
            'period_end'=>$end,
            'source_filter'=>$filter,
            'filter_warning'=>$filterWarning,
            'unmatched'=>array_values(array_unique($unmatched)),
            'rows'=>$rows
        ];
    }

    public function save(array $preview, array $campaign, int $userId): int {
        if ($preview['filter_warning']) {
            throw new RuntimeException('Import bloqué : le filtre du fichier ne correspond pas à la campagne choisie.');
        }
        if ($preview['unmatched']) {
            throw new RuntimeException('Import bloqué : certains agents ne sont pas reconnus.');
        }

        $this->pdo->beginTransaction();
        try {
            $driver = (string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            $insertSql = "INSERT INTO imports
              (campaign_id,uploaded_by,original_filename,file_hash,source_filter,period_start,period_end,sheet_name,status,total_agents)
              VALUES (?,?,?,?,?,?,?,'Recap Mois','validated',?)";
            if ($driver === 'pgsql') {
                $insertSql .= ' RETURNING id';
            }
            $q=$this->pdo->prepare($insertSql);
            $q->execute([
                $campaign['id'],$userId,$preview['filename'],$preview['file_hash'],
                $preview['source_filter'],$preview['period_start'],$preview['period_end'],count($preview['rows'])
            ]);
            $importId = $driver === 'pgsql'
                ? (int)$q->fetchColumn()
                : (int)$this->pdo->lastInsertId();

            $fields=['panne','heures_briefs','heures_prod','cu','cu_plus','dp','pa','ind_dp',
              'don_en_ligne','pa_en_ligne','refus','rac','mt_don','mt_pa','cu_h','tx_promesse',
              'tx_del','tx_courrier','tx_pa','tx_pa_en_ligne','rac_h','don_moyen','pa_moyen'];
            $columns=implode(',', $fields);
            $marks=implode(',', array_fill(0,count($fields),'?'));
            $sql="INSERT INTO reporting_rows(import_id,agent_id,source_agent_name,$columns) VALUES (?,?,?,$marks)";
            $ins=$this->pdo->prepare($sql);
            foreach ($preview['rows'] as $row) {
                $values=[$importId,$row['agent_id'],$row['agent_name']];
                foreach($fields as $f) $values[]=$row[$f] ?? 0;
                $ins->execute($values);
            }
            $this->pdo->commit();
            return $importId;
        } catch(Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }
}
