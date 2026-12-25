<?php
declare(strict_types=1);

function ap_json(array $data, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, private');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function ap_read_json_body(int $maxBytes = 65536): string {
    $maxBytes = max(1, min(1048576, $maxBytes));
    $contentType = strtolower(trim(explode(';', (string)($_SERVER['CONTENT_TYPE'] ?? ''))[0]));
    if ($contentType !== 'application/json') {
        ap_json(['ok' => false, 'error' => 'Content-Type deve ser application/json.'], 415);
    }

    $contentLength = (string)($_SERVER['CONTENT_LENGTH'] ?? '');
    if ($contentLength !== '') {
        if (!ctype_digit($contentLength)) {
            ap_json(['ok' => false, 'error' => 'Tamanho da requisição inválido.'], 400);
        }
        if ((int)$contentLength > $maxBytes) {
            ap_json(['ok' => false, 'error' => 'Corpo da requisição excede o limite permitido.'], 413);
        }
    }

    $raw = file_get_contents('php://input', false, null, 0, $maxBytes + 1);
    if ($raw === false) {
        throw new RuntimeException('Não foi possível ler o corpo da requisição.');
    }
    if (strlen($raw) > $maxBytes) {
        ap_json(['ok' => false, 'error' => 'Corpo da requisição excede o limite permitido.'], 413);
    }
    return $raw;
}

function ap_bootstrap(bool $startSession = true): PDO {
    if ($startSession && session_status() !== PHP_SESSION_ACTIVE) {
        ini_set('session.use_strict_mode', '1');
        ini_set('session.cookie_httponly', '1');
        ini_set('session.cookie_secure', '1');
        ini_set('session.cookie_samesite', 'Lax');
        session_name('alllogic_partner');
        session_start();
    }

    $dataDir = __DIR__ . '/data';
    if (!is_dir($dataDir) && !mkdir($dataDir, 0700, true) && !is_dir($dataDir)) {
        throw new RuntimeException('Não foi possível preparar o armazenamento.');
    }
    @chmod($dataDir, 0700);
    $denyFile = $dataDir . '/.htaccess';
    if (!is_file($denyFile)) {
        file_put_contents($denyFile, "Require all denied\nDeny from all\n");
    }
    $dbFile = $dataDir . '/partners.sqlite';
    $pdo = new PDO('sqlite:' . $dbFile, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    @chmod($dbFile, 0600);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA journal_mode = WAL');
    $pdo->exec('PRAGMA busy_timeout = 5000');

    $pdo->exec("CREATE TABLE IF NOT EXISTS affiliates (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        code TEXT NOT NULL UNIQUE,
        name TEXT NOT NULL,
        email TEXT NOT NULL COLLATE NOCASE UNIQUE,
        phone TEXT NOT NULL,
        person_type TEXT NOT NULL DEFAULT 'pf',
        pix_type TEXT NOT NULL DEFAULT 'cpf',
        pix_key TEXT NOT NULL,
        password_hash TEXT,
        must_change_password INTEGER NOT NULL DEFAULT 0,
        status TEXT NOT NULL DEFAULT 'active',
        terms_accepted_at TEXT,
        registered_at TEXT NOT NULL,
        updated_at TEXT NOT NULL
    )");
    $affiliateColumns = $pdo->query('PRAGMA table_info(affiliates)')->fetchAll();
    $affiliateColumnNames = array_column($affiliateColumns, 'name');
    if (!in_array('must_change_password', $affiliateColumnNames, true)) {
        $pdo->exec('ALTER TABLE affiliates ADD COLUMN must_change_password INTEGER NOT NULL DEFAULT 0');
    }
    $extraAffiliateColumns = [
        'document_number' => "TEXT NOT NULL DEFAULT ''",
        'birth_date' => "TEXT NOT NULL DEFAULT ''",
        'pis_nit' => "TEXT NOT NULL DEFAULT ''",
        'trade_name' => "TEXT NOT NULL DEFAULT ''",
        'tax_regime' => "TEXT NOT NULL DEFAULT ''",
        'municipal_registration' => "TEXT NOT NULL DEFAULT ''",
        'legal_rep_name' => "TEXT NOT NULL DEFAULT ''",
        'legal_rep_cpf' => "TEXT NOT NULL DEFAULT ''",
        'promotion_channel' => "TEXT NOT NULL DEFAULT ''",
        'website_url' => "TEXT NOT NULL DEFAULT ''",
        'address_zip' => "TEXT NOT NULL DEFAULT ''",
        'address_street' => "TEXT NOT NULL DEFAULT ''",
        'address_number' => "TEXT NOT NULL DEFAULT ''",
        'address_complement' => "TEXT NOT NULL DEFAULT ''",
        'address_neighborhood' => "TEXT NOT NULL DEFAULT ''",
        'address_city' => "TEXT NOT NULL DEFAULT ''",
        'address_state' => "TEXT NOT NULL DEFAULT ''",
    ];
    foreach ($extraAffiliateColumns as $col => $definition) {
        if (!in_array($col, $affiliateColumnNames, true)) {
            $pdo->exec("ALTER TABLE affiliates ADD COLUMN {$col} {$definition}");
        }
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS referral_clicks (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        affiliate_id INTEGER NOT NULL,
        landing_path TEXT NOT NULL,
        referrer_host TEXT,
        clicked_at TEXT NOT NULL,
        FOREIGN KEY (affiliate_id) REFERENCES affiliates(id)
    )");
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_clicks_affiliate_date ON referral_clicks(affiliate_id, clicked_at)');
    $pdo->exec("CREATE TABLE IF NOT EXISTS affiliate_event_receipts (
        event_id TEXT PRIMARY KEY,
        event_type TEXT NOT NULL,
        received_at TEXT NOT NULL
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS affiliate_commissions (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        affiliate_id INTEGER NOT NULL,
        event_id TEXT NOT NULL,
        asaas_payment_id TEXT NOT NULL UNIQUE,
        asaas_subscription_id TEXT,
        plan_id TEXT NOT NULL,
        category TEXT NOT NULL,
        gross_amount NUMERIC NOT NULL,
        commission_rate_bps INTEGER NOT NULL,
        commission_amount NUMERIC NOT NULL,
        status TEXT NOT NULL CHECK (status IN ('pending', 'paid', 'reversed')),
        paid_at TEXT NOT NULL,
        created_at TEXT NOT NULL,
        reversed_at TEXT,
        reversal_event_id TEXT,
        FOREIGN KEY (affiliate_id) REFERENCES affiliates(id)
    )");
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_commissions_affiliate_date ON affiliate_commissions(affiliate_id, paid_at)');
    $pdo->exec("CREATE TABLE IF NOT EXISTS affiliate_payouts (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        affiliate_id INTEGER NOT NULL,
        period TEXT NOT NULL,
        closing_date TEXT NOT NULL DEFAULT '',
        amount NUMERIC NOT NULL,
        commission_count INTEGER NOT NULL,
        pix_reference TEXT NOT NULL,
        paid_at TEXT NOT NULL,
        created_at TEXT NOT NULL,
        UNIQUE (affiliate_id, period),
        FOREIGN KEY (affiliate_id) REFERENCES affiliates(id)
    )");
    $payoutColumns = $pdo->query('PRAGMA table_info(affiliate_payouts)')->fetchAll();
    if (!array_filter($payoutColumns, static fn(array $column): bool => $column['name'] === 'closing_date')) {
        $pdo->exec("ALTER TABLE affiliate_payouts ADD COLUMN closing_date TEXT NOT NULL DEFAULT ''");
    }
    $commissionColumns = $pdo->query('PRAGMA table_info(affiliate_commissions)')->fetchAll();
    if (!array_filter($commissionColumns, static fn(array $column): bool => $column['name'] === 'payout_id')) {
        $pdo->exec('ALTER TABLE affiliate_commissions ADD COLUMN payout_id INTEGER');
    }
    $affiliateColumns = $pdo->query('PRAGMA table_info(affiliates)')->fetchAll();
    if (!array_filter($affiliateColumns, static fn(array $column): bool => $column['name'] === 'closed_at')) {
        $pdo->exec('ALTER TABLE affiliates ADD COLUMN closed_at TEXT');
    }
    if (!array_filter($affiliateColumns, static fn(array $column): bool => $column['name'] === 'close_reason')) {
        $pdo->exec('ALTER TABLE affiliates ADD COLUMN close_reason TEXT');
    }

    $pdo->exec("CREATE TABLE IF NOT EXISTS affiliate_payout_transfers (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        payout_id INTEGER NOT NULL,
        affiliate_id INTEGER NOT NULL,
        amount NUMERIC NOT NULL CHECK (amount > 0),
        pix_reference TEXT NOT NULL,
        operator TEXT NOT NULL,
        paid_at TEXT NOT NULL,
        created_at TEXT NOT NULL,
        UNIQUE (affiliate_id, pix_reference),
        FOREIGN KEY (payout_id) REFERENCES affiliate_payouts(id),
        FOREIGN KEY (affiliate_id) REFERENCES affiliates(id)
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS affiliate_payout_items (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        transfer_id INTEGER NOT NULL,
        payout_id INTEGER NOT NULL,
        commission_id INTEGER NOT NULL,
        amount NUMERIC NOT NULL CHECK (amount > 0),
        created_at TEXT NOT NULL,
        UNIQUE (transfer_id, commission_id),
        FOREIGN KEY (transfer_id) REFERENCES affiliate_payout_transfers(id),
        FOREIGN KEY (payout_id) REFERENCES affiliate_payouts(id),
        FOREIGN KEY (commission_id) REFERENCES affiliate_commissions(id)
    )");
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_payout_transfers_batch ON affiliate_payout_transfers(payout_id, paid_at)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_payout_items_commission ON affiliate_payout_items(commission_id, id)');
    $pdo->exec("CREATE TABLE IF NOT EXISTS affiliate_withdrawal_requests (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        affiliate_id INTEGER NOT NULL,
        amount NUMERIC NOT NULL CHECK (amount > 0),
        pix_type TEXT NOT NULL,
        pix_key_last4 TEXT NOT NULL DEFAULT '',
        status TEXT NOT NULL DEFAULT 'requested',
        transfer_reference TEXT NOT NULL DEFAULT '',
        note TEXT NOT NULL DEFAULT '',
        requested_at TEXT NOT NULL,
        reviewed_at TEXT,
        reviewed_by TEXT NOT NULL DEFAULT '',
        FOREIGN KEY (affiliate_id) REFERENCES affiliates(id)
    )");
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_withdrawal_requests_affiliate ON affiliate_withdrawal_requests(affiliate_id, requested_at)');
    $pdo->exec("CREATE TRIGGER IF NOT EXISTS trg_payout_transfers_no_update
        BEFORE UPDATE ON affiliate_payout_transfers BEGIN SELECT RAISE(ABORT, 'affiliate_payout_transfers is append-only'); END");
    $pdo->exec("CREATE TRIGGER IF NOT EXISTS trg_payout_transfers_no_delete
        BEFORE DELETE ON affiliate_payout_transfers BEGIN SELECT RAISE(ABORT, 'affiliate_payout_transfers is append-only'); END");
    $pdo->exec("CREATE TRIGGER IF NOT EXISTS trg_payout_items_no_update
        BEFORE UPDATE ON affiliate_payout_items BEGIN SELECT RAISE(ABORT, 'affiliate_payout_items is append-only'); END");
    $pdo->exec("CREATE TRIGGER IF NOT EXISTS trg_payout_items_no_delete
        BEFORE DELETE ON affiliate_payout_items BEGIN SELECT RAISE(ABORT, 'affiliate_payout_items is append-only'); END");

    // Backfill auditável de lotes históricos antes de permitir múltiplas transferências.
    $legacyBatches = $pdo->query("SELECT p.* FROM affiliate_payouts p
        WHERE p.amount > 0
          AND NOT EXISTS (SELECT 1 FROM affiliate_payout_transfers t WHERE t.payout_id = p.id)")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($legacyBatches as $legacyBatch) {
        $reference = trim((string)$legacyBatch['pix_reference']);
        if ($reference === '') $reference = 'LEGACY-PAYOUT-' . (int)$legacyBatch['id'];
        $transferInsert = $pdo->prepare("INSERT OR IGNORE INTO affiliate_payout_transfers
            (payout_id, affiliate_id, amount, pix_reference, operator, paid_at, created_at)
            VALUES (:payout, :affiliate, :amount, :reference, 'legacy-import', :paid, :created)");
        $transferInsert->execute([
            ':payout' => (int)$legacyBatch['id'], ':affiliate' => (int)$legacyBatch['affiliate_id'],
            ':amount' => (float)$legacyBatch['amount'], ':reference' => $reference,
            ':paid' => (string)$legacyBatch['paid_at'], ':created' => (string)$legacyBatch['created_at'],
        ]);
        $transferLookup = $pdo->prepare('SELECT id FROM affiliate_payout_transfers WHERE payout_id = :payout AND pix_reference = :reference LIMIT 1');
        $transferLookup->execute([':payout' => (int)$legacyBatch['id'], ':reference' => $reference]);
        $transferId = (int)$transferLookup->fetchColumn();
        if ($transferId <= 0) continue;
        $legacyCommissions = $pdo->prepare("SELECT c.id, CASE
            WHEN EXISTS (SELECT 1 FROM affiliate_financial_ledger l WHERE l.commission_id = c.id AND l.entry_type = 'payout')
            THEN -COALESCE((SELECT SUM(l.amount) FROM affiliate_financial_ledger l WHERE l.commission_id = c.id AND l.entry_type = 'payout'), 0)
            ELSE c.commission_amount END AS paid_amount
            FROM affiliate_commissions c WHERE c.payout_id = :payout AND c.affiliate_id = :affiliate");
        $legacyCommissions->execute([':payout' => (int)$legacyBatch['id'], ':affiliate' => (int)$legacyBatch['affiliate_id']]);
        foreach ($legacyCommissions->fetchAll(PDO::FETCH_ASSOC) as $legacyCommission) {
            $paidAmount = round((float)$legacyCommission['paid_amount'], 2);
            if ($paidAmount <= 0) continue;
            $itemInsert = $pdo->prepare("INSERT OR IGNORE INTO affiliate_payout_items
                (transfer_id, payout_id, commission_id, amount, created_at) VALUES (?, ?, ?, ?, ?)");
            $itemInsert->execute([$transferId, (int)$legacyBatch['id'], (int)$legacyCommission['id'], $paidAmount, (string)$legacyBatch['created_at']]);
        }
    }

    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_commissions_payout ON affiliate_commissions(payout_id)');
    $commissionSourceColumns = $pdo->query('PRAGMA table_info(affiliate_commissions)')->fetchAll();
    if (!array_filter($commissionSourceColumns, static fn(array $column): bool => $column['name'] === 'commission_source')) {
        $pdo->exec("ALTER TABLE affiliate_commissions ADD COLUMN commission_source TEXT NOT NULL DEFAULT 'asaas'");
    }
    if (!array_filter($commissionSourceColumns, static fn(array $column): bool => $column['name'] === 'source_reference')) {
        $pdo->exec('ALTER TABLE affiliate_commissions ADD COLUMN source_reference TEXT');
    }
    $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS idx_commissions_source_reference
        ON affiliate_commissions(commission_source, source_reference) WHERE source_reference IS NOT NULL");
    $pdo->exec("CREATE TABLE IF NOT EXISTS affiliate_financial_audit (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        affiliate_id INTEGER NOT NULL,
        commission_id INTEGER NOT NULL,
        action TEXT NOT NULL,
        amount NUMERIC NOT NULL,
        operator TEXT NOT NULL,
        source_reference TEXT NOT NULL,
        note TEXT NOT NULL,
        created_at TEXT NOT NULL,
        FOREIGN KEY (affiliate_id) REFERENCES affiliates(id),
        FOREIGN KEY (commission_id) REFERENCES affiliate_commissions(id)
    )");
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_financial_audit_affiliate_date ON affiliate_financial_audit(affiliate_id, created_at)');
    $pdo->exec("CREATE TABLE IF NOT EXISTS affiliate_admin_audit (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        affiliate_id INTEGER NOT NULL,
        action TEXT NOT NULL,
        previous_status TEXT NOT NULL,
        new_status TEXT NOT NULL,
        operator TEXT NOT NULL,
        note TEXT,
        created_at TEXT NOT NULL,
        FOREIGN KEY (affiliate_id) REFERENCES affiliates(id)
    )");
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_affiliate_admin_audit_affiliate ON affiliate_admin_audit(affiliate_id, created_at)');
    $pdo->exec("CREATE TABLE IF NOT EXISTS affiliate_security_notifications (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        event_id TEXT NOT NULL UNIQUE,
        affiliate_id INTEGER NOT NULL,
        recipient_email TEXT NOT NULL,
        event_type TEXT NOT NULL CHECK (event_type IN ('pix_key_changed')),
        pix_type TEXT NOT NULL,
        pix_key_suffix TEXT NOT NULL,
        status TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'processing', 'sent', 'failed')),
        attempts INTEGER NOT NULL DEFAULT 0,
        max_attempts INTEGER NOT NULL DEFAULT 5,
        next_attempt_at TEXT NOT NULL,
        claimed_at TEXT,
        sent_at TEXT,
        last_error_category TEXT,
        created_at TEXT NOT NULL,
        FOREIGN KEY (affiliate_id) REFERENCES affiliates(id)
    )");
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_affiliate_security_notifications_due ON affiliate_security_notifications(status, next_attempt_at, id)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_affiliate_security_notifications_claimed ON affiliate_security_notifications(status, claimed_at)');
    $affiliateColumns = $pdo->query('PRAGMA table_info(affiliates)')->fetchAll();
    $affiliateColumnNames = array_column($affiliateColumns, 'name');
    if (!in_array('portfolio_eligibility', $affiliateColumnNames, true)) {
        $pdo->exec("ALTER TABLE affiliates ADD COLUMN portfolio_eligibility TEXT NOT NULL DEFAULT 'active'");
    }
    if (!in_array('termination_reason', $affiliateColumnNames, true)) {
        $pdo->exec('ALTER TABLE affiliates ADD COLUMN termination_reason TEXT');
    }
    if (!in_array('terminated_at', $affiliateColumnNames, true)) {
        $pdo->exec('ALTER TABLE affiliates ADD COLUMN terminated_at TEXT');
    }
    if (!in_array('terms_version', $affiliateColumnNames, true)) {
        $pdo->exec('ALTER TABLE affiliates ADD COLUMN terms_version TEXT');
    }

    $commissionSourceColumns = $pdo->query('PRAGMA table_info(affiliate_commissions)')->fetchAll();
    $commissionColumnNames = array_column($commissionSourceColumns, 'name');
    if (!in_array('original_gross_amount', $commissionColumnNames, true)) {
        $pdo->exec('ALTER TABLE affiliate_commissions ADD COLUMN original_gross_amount NUMERIC');
        $pdo->exec('UPDATE affiliate_commissions SET original_gross_amount = gross_amount WHERE original_gross_amount IS NULL');
    }
    if (!in_array('cumulative_refunded_amount', $commissionColumnNames, true)) {
        $pdo->exec('ALTER TABLE affiliate_commissions ADD COLUMN cumulative_refunded_amount NUMERIC NOT NULL DEFAULT 0');
    }
    if (!in_array('reserved_amount', $commissionColumnNames, true)) {
        $pdo->exec('ALTER TABLE affiliate_commissions ADD COLUMN reserved_amount NUMERIC NOT NULL DEFAULT 0');
    }

    $pdo->exec("CREATE TABLE IF NOT EXISTS affiliate_financial_ledger (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        affiliate_id INTEGER NOT NULL,
        commission_id INTEGER,
        entry_type TEXT NOT NULL CHECK (entry_type IN ('commission_credit', 'refund_reversal', 'chargeback_reserve', 'chargeback_release', 'chargeback_reversal', 'payout', 'compensation', 'manual_adjustment')),
        amount NUMERIC NOT NULL CHECK (amount <> 0),
        source_type TEXT NOT NULL,
        source_reference TEXT NOT NULL,
        effective_at TEXT NOT NULL,
        created_at TEXT NOT NULL,
        operator TEXT NOT NULL DEFAULT 'system',
        note TEXT NOT NULL DEFAULT '',
        FOREIGN KEY (affiliate_id) REFERENCES affiliates(id),
        FOREIGN KEY (commission_id) REFERENCES affiliate_commissions(id),
        UNIQUE (source_type, source_reference)
    )");
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_financial_ledger_affiliate_date ON affiliate_financial_ledger(affiliate_id, effective_at, id)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_financial_ledger_commission ON affiliate_financial_ledger(commission_id, id)');
    $pdo->exec("CREATE TRIGGER IF NOT EXISTS trg_financial_ledger_no_update BEFORE UPDATE ON affiliate_financial_ledger BEGIN SELECT RAISE(ABORT, 'financial ledger is append-only'); END");
    $pdo->exec("CREATE TRIGGER IF NOT EXISTS trg_financial_ledger_no_delete BEFORE DELETE ON affiliate_financial_ledger BEGIN SELECT RAISE(ABORT, 'financial ledger is append-only'); END");

    $pdo->exec("CREATE TABLE IF NOT EXISTS affiliate_payment_snapshots (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        asaas_payment_id TEXT NOT NULL UNIQUE,
        affiliate_id INTEGER NOT NULL,
        affiliate_code TEXT NOT NULL,
        plan_id TEXT NOT NULL,
        category TEXT NOT NULL,
        billing_cycle TEXT NOT NULL DEFAULT 'monthly',
        original_amount NUMERIC NOT NULL,
        eligible_amount NUMERIC NOT NULL,
        commission_rate_bps INTEGER NOT NULL,
        commission_amount NUMERIC NOT NULL,
        currency TEXT NOT NULL DEFAULT 'BRL',
        attribution_reference TEXT NOT NULL,
        schema_version INTEGER NOT NULL DEFAULT 1,
        created_at TEXT NOT NULL,
        FOREIGN KEY (affiliate_id) REFERENCES affiliates(id)
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS affiliate_manual_leads (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        protocol TEXT NOT NULL UNIQUE,
        affiliate_id INTEGER NOT NULL,
        normalized_email TEXT,
        normalized_phone TEXT,
        company_name TEXT,
        status TEXT NOT NULL CHECK (status IN ('submitted', 'accepted', 'rejected', 'expired', 'converted')),
        submitted_at TEXT NOT NULL,
        reviewed_at TEXT,
        expires_at TEXT,
        protected_until TEXT,
        reviewer TEXT,
        review_note TEXT,
        converted_at TEXT,
        conversion_reference TEXT,
        created_at TEXT NOT NULL,
        updated_at TEXT NOT NULL,
        FOREIGN KEY (affiliate_id) REFERENCES affiliates(id)
    )");
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_manual_leads_affiliate_status ON affiliate_manual_leads(affiliate_id, status, submitted_at)');
    $manualLeadColumns = $pdo->query('PRAGMA table_info(affiliate_manual_leads)')->fetchAll();
    $manualLeadColumnNames = array_column($manualLeadColumns, 'name');
    $manualLeadMigrations = [
        'company_cnpj' => 'ALTER TABLE affiliate_manual_leads ADD COLUMN company_cnpj TEXT',
        'person_type' => "ALTER TABLE affiliate_manual_leads ADD COLUMN person_type TEXT NOT NULL DEFAULT 'pj'",
        'website' => 'ALTER TABLE affiliate_manual_leads ADD COLUMN website TEXT',
        'professional_profile' => 'ALTER TABLE affiliate_manual_leads ADD COLUMN professional_profile TEXT',
        'contact_name' => 'ALTER TABLE affiliate_manual_leads ADD COLUMN contact_name TEXT',
        'product_interest' => 'ALTER TABLE affiliate_manual_leads ADD COLUMN product_interest TEXT',
        'lawful_basis_confirmed' => 'ALTER TABLE affiliate_manual_leads ADD COLUMN lawful_basis_confirmed INTEGER NOT NULL DEFAULT 0',
        'review_due_at' => 'ALTER TABLE affiliate_manual_leads ADD COLUMN review_due_at TEXT',
        'accepted_at' => 'ALTER TABLE affiliate_manual_leads ADD COLUMN accepted_at TEXT',
        'proposal_sent_at' => 'ALTER TABLE affiliate_manual_leads ADD COLUMN proposal_sent_at TEXT',
        'proposal_expires_at' => 'ALTER TABLE affiliate_manual_leads ADD COLUMN proposal_expires_at TEXT',
        'last_click_affiliate_id' => 'ALTER TABLE affiliate_manual_leads ADD COLUMN last_click_affiliate_id INTEGER',
        'last_click_at' => 'ALTER TABLE affiliate_manual_leads ADD COLUMN last_click_at TEXT',
        'resolved_affiliate_id' => 'ALTER TABLE affiliate_manual_leads ADD COLUMN resolved_affiliate_id INTEGER',
        'attribution_outcome' => "ALTER TABLE affiliate_manual_leads ADD COLUMN attribution_outcome TEXT NOT NULL DEFAULT 'pending_review'",
        'rejection_reason_code' => 'ALTER TABLE affiliate_manual_leads ADD COLUMN rejection_reason_code TEXT',
        'affiliate_message' => 'ALTER TABLE affiliate_manual_leads ADD COLUMN affiliate_message TEXT',
        'anonymized_at' => 'ALTER TABLE affiliate_manual_leads ADD COLUMN anonymized_at TEXT',
    ];
    foreach ($manualLeadMigrations as $column => $sql) {
        if (!in_array($column, $manualLeadColumnNames, true)) $pdo->exec($sql);
    }
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_manual_leads_cnpj ON affiliate_manual_leads(company_cnpj, status)');
    $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS uq_manual_leads_active_email ON affiliate_manual_leads(normalized_email) WHERE normalized_email IS NOT NULL AND status IN ('submitted','accepted')");
    $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS uq_manual_leads_active_phone ON affiliate_manual_leads(normalized_phone) WHERE normalized_phone IS NOT NULL AND status IN ('submitted','accepted')");
    $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS uq_manual_leads_active_cnpj ON affiliate_manual_leads(company_cnpj) WHERE company_cnpj IS NOT NULL AND status IN ('submitted','accepted')");
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_manual_leads_expiry ON affiliate_manual_leads(status, protected_until)');
    $pdo->exec("CREATE TABLE IF NOT EXISTS affiliate_manual_lead_audit (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        lead_id INTEGER NOT NULL,
        affiliate_id INTEGER NOT NULL,
        action TEXT NOT NULL,
        previous_status TEXT,
        new_status TEXT NOT NULL,
        operator TEXT NOT NULL,
        note TEXT,
        metadata_json TEXT NOT NULL DEFAULT '{}',
        created_at TEXT NOT NULL,
        FOREIGN KEY (lead_id) REFERENCES affiliate_manual_leads(id),
        FOREIGN KEY (affiliate_id) REFERENCES affiliates(id)
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS affiliate_manual_lead_notifications (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        lead_id INTEGER NOT NULL,
        affiliate_id INTEGER NOT NULL,
        event_type TEXT NOT NULL CHECK (event_type IN ('submitted','accepted','rejected','expired','converted')),
        status TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','processing','sent','failed')),
        attempts INTEGER NOT NULL DEFAULT 0,
        max_attempts INTEGER NOT NULL DEFAULT 5,
        next_attempt_at TEXT,
        claimed_at TEXT,
        sent_at TEXT,
        last_error_category TEXT,
        created_at TEXT NOT NULL,
        UNIQUE (lead_id, event_type),
        FOREIGN KEY (lead_id) REFERENCES affiliate_manual_leads(id),
        FOREIGN KEY (affiliate_id) REFERENCES affiliates(id)
    )");
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_manual_lead_notifications_pending ON affiliate_manual_lead_notifications(status, next_attempt_at, created_at)');
    $pdo->exec("CREATE TABLE IF NOT EXISTS affiliate_manual_lead_conversion_events (
        event_id TEXT PRIMARY KEY,
        lead_id INTEGER NOT NULL,
        affiliate_id INTEGER NOT NULL,
        payment_reference TEXT NOT NULL,
        received_at TEXT NOT NULL,
        FOREIGN KEY (lead_id) REFERENCES affiliate_manual_leads(id),
        FOREIGN KEY (affiliate_id) REFERENCES affiliates(id)
    )");
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_manual_lead_conversion_events_lead ON affiliate_manual_lead_conversion_events(lead_id, received_at)');
    $pdo->exec("CREATE TRIGGER IF NOT EXISTS trg_manual_lead_conversion_events_no_update
        BEFORE UPDATE ON affiliate_manual_lead_conversion_events BEGIN SELECT RAISE(ABORT, 'affiliate_manual_lead_conversion_events is append-only'); END");
    $pdo->exec("CREATE TRIGGER IF NOT EXISTS trg_manual_lead_conversion_events_no_delete
        BEFORE DELETE ON affiliate_manual_lead_conversion_events BEGIN SELECT RAISE(ABORT, 'affiliate_manual_lead_conversion_events is append-only'); END");
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_manual_lead_audit_lead ON affiliate_manual_lead_audit(lead_id, id)');
    $pdo->exec("CREATE TRIGGER IF NOT EXISTS trg_manual_lead_audit_no_update
        BEFORE UPDATE ON affiliate_manual_lead_audit BEGIN SELECT RAISE(ABORT, 'affiliate_manual_lead_audit is append-only'); END");
    $pdo->exec("CREATE TRIGGER IF NOT EXISTS trg_manual_lead_audit_no_delete
        BEFORE DELETE ON affiliate_manual_lead_audit BEGIN SELECT RAISE(ABORT, 'affiliate_manual_lead_audit is append-only'); END");
    $identityTrigger = $pdo->query("SELECT sql FROM sqlite_master WHERE type='trigger' AND name='trg_manual_leads_immutable_identity'")->fetchColumn();
    if (!$identityTrigger || stripos((string)$identityTrigger, 'except privacy anonymization') === false) {
        $pdo->exec('DROP TRIGGER IF EXISTS trg_manual_leads_immutable_identity');
        $pdo->exec("CREATE TRIGGER trg_manual_leads_immutable_identity
        BEFORE UPDATE OF protocol, affiliate_id, normalized_email, normalized_phone, company_name,
            submitted_at, created_at, company_cnpj, website, contact_name, product_interest, lawful_basis_confirmed
        ON affiliate_manual_leads
        WHEN NEW.protocol IS NOT OLD.protocol OR NEW.affiliate_id IS NOT OLD.affiliate_id OR
             NEW.submitted_at IS NOT OLD.submitted_at OR NEW.created_at IS NOT OLD.created_at OR
             NEW.lawful_basis_confirmed IS NOT OLD.lawful_basis_confirmed OR
             (NEW.normalized_email IS NOT OLD.normalized_email AND NEW.normalized_email IS NOT NULL) OR
             (NEW.normalized_phone IS NOT OLD.normalized_phone AND NEW.normalized_phone IS NOT NULL) OR
             (NEW.company_name IS NOT OLD.company_name AND NEW.company_name IS NOT NULL) OR
             (NEW.company_cnpj IS NOT OLD.company_cnpj AND NEW.company_cnpj IS NOT NULL) OR
             (NEW.website IS NOT OLD.website AND NEW.website IS NOT NULL) OR
             (NEW.contact_name IS NOT OLD.contact_name AND NEW.contact_name IS NOT NULL) OR
             (NEW.product_interest IS NOT OLD.product_interest AND NEW.product_interest IS NOT NULL)
        BEGIN SELECT RAISE(ABORT, 'manual lead identity is immutable except privacy anonymization'); END");
    }
    $pdo->exec("CREATE TRIGGER IF NOT EXISTS trg_manual_leads_valid_status_transition
        BEFORE UPDATE OF status ON affiliate_manual_leads
        WHEN NOT (
            OLD.status = NEW.status OR
            (OLD.status = 'submitted' AND NEW.status IN ('accepted','rejected')) OR
            (OLD.status = 'accepted' AND NEW.status IN ('expired','converted'))
        )
        BEGIN SELECT RAISE(ABORT, 'invalid manual lead status transition'); END");

    $pdo->exec("CREATE TABLE IF NOT EXISTS affiliate_disputes (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        dispute_reference TEXT NOT NULL UNIQUE,
        asaas_payment_id TEXT NOT NULL,
        commission_id INTEGER NOT NULL,
        affected_amount NUMERIC NOT NULL,
        status TEXT NOT NULL CHECK (status IN ('opened', 'debited', 'won_pending_reversal', 'released', 'lost', 'closed')),
        opened_at TEXT NOT NULL,
        updated_at TEXT NOT NULL,
        resolved_at TEXT,
        last_event_reference TEXT,
        FOREIGN KEY (commission_id) REFERENCES affiliate_commissions(id)
    )");
    $disputeColumns = $pdo->query('PRAGMA table_info(affiliate_disputes)')->fetchAll();
    $disputeColumnNames = array_column($disputeColumns, 'name');
    if (!in_array('reserved_amount', $disputeColumnNames, true)) {
        $pdo->exec('ALTER TABLE affiliate_disputes ADD COLUMN reserved_amount NUMERIC NOT NULL DEFAULT 0');
    }
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_affiliate_disputes_payment ON affiliate_disputes(asaas_payment_id, status)');
    $pdo->exec("CREATE TABLE IF NOT EXISTS app_meta (meta_key TEXT PRIMARY KEY, meta_value TEXT NOT NULL)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS auth_throttle (
        attempt_key TEXT PRIMARY KEY,
        attempts INTEGER NOT NULL,
        window_started_at INTEGER NOT NULL,
        blocked_until INTEGER NOT NULL DEFAULT 0
    )");

    $migration = $pdo->query("SELECT meta_value FROM app_meta WHERE meta_key = 'legacy_json_migrated'")->fetchColumn();
    if (!$migration) {
        ap_migrate_legacy($pdo, $dataDir . '/affiliates.json');
        $mark = $pdo->prepare("INSERT OR REPLACE INTO app_meta (meta_key, meta_value) VALUES ('legacy_json_migrated', :value)");
        $mark->execute([':value' => date('c')]);
    }
    return $pdo;
}

function ap_migrate_legacy(PDO $pdo, string $legacyFile): void {
    if (!is_file($legacyFile)) return;
    $raw = file_get_contents($legacyFile);
    $rows = $raw !== false ? json_decode($raw, true) : null;
    if (!is_array($rows)) return;

    $insert = $pdo->prepare("INSERT OR IGNORE INTO affiliates
        (code, name, email, phone, person_type, pix_type, pix_key, password_hash, status, registered_at, updated_at)
        VALUES (:code, :name, :email, :phone, :person_type, :pix_type, :pix_key, NULL, 'legacy_pending', :registered_at, :updated_at)");
    foreach ($rows as $row) {
        if (!is_array($row) || empty($row['code']) || empty($row['email'])) continue;
        $registered = (string)($row['registeredAt'] ?? date('c'));
        $insert->execute([
            ':code' => (string)$row['code'],
            ':name' => (string)($row['name'] ?? ''),
            ':email' => strtolower(trim((string)$row['email'])),
            ':phone' => (string)($row['phone'] ?? ''),
            ':person_type' => (string)($row['personType'] ?? 'pf'),
            ':pix_type' => (string)($row['pixType'] ?? 'cpf'),
            ':pix_key' => (string)($row['pixKey'] ?? ''),
            ':registered_at' => $registered,
            ':updated_at' => $registered,
        ]);
    }
}

function ap_csrf(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return (string)$_SESSION['csrf'];
}

function ap_require_csrf(): void {
    $provided = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($provided) || empty($_SESSION['csrf']) || !hash_equals((string)$_SESSION['csrf'], $provided)) {
        ap_json(['ok' => false, 'error' => 'Sessão expirada. Atualize a página e tente novamente.'], 419);
    }
}

function ap_current(PDO $pdo): array {
    $id = (int)($_SESSION['affiliate_id'] ?? 0);
    if ($id < 1) ap_json(['ok' => false, 'error' => 'Autenticação necessária.'], 401);
    $stmt = $pdo->prepare('SELECT id, code, name, status, phone, pix_type, pix_key, registered_at FROM affiliates WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $affiliate = $stmt->fetch();
    if (!$affiliate || $affiliate['status'] !== 'active') {
        $_SESSION = [];
        session_destroy();
        ap_json(['ok' => false, 'error' => 'Acesso indisponível. Entre em contato com a AllLogic Online.'], 403);
    }
    return $affiliate;
}

function ap_body(): array {
    $body = json_decode(file_get_contents('php://input'), true);
    return is_array($body) ? $body : [];
}
