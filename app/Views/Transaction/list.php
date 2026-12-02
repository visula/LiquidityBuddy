<?= $this->extend("layouts/default") ?>
<?= $this->section("title") ?> <?= $StoredText['ScreenTitle'] ?> <?= $this->endSection() ?>
<?= $this->section("header") ?> <?= $StoredText['Header'] ?> <?= $this->endSection() ?>
<?= $this->section("styles") ?>
<?= $this->endSection() ?>
<?= $this->section("content") ?>
    <div class="container">
        <div class="row">
            <div class="col-12">
                <div class="lb-card">
                    <?= $transaction_details_container ?>
                </div>
            </div>
            <div class="col-12">
                <div class="lb-card">
                    <?= view('Transaction/monthly_summary_module', ['monthlySummary' => $monthlySummary ?? [], 'title' => 'Monthly summary (last 12 months)']) ?>
                </div>
            </div>
        </div>
    </div>
<?= $this->endSection() ?>
