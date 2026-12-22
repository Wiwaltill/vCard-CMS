<?php
header('X-Robots-Tag: noindex, nofollow');
require_once __DIR__ . '/../includes/functions.php';
require_installed();
require_login();
$config = get_config();
$message = '';

if (isset($_GET['export'])) {
    $contacts = load_contacts();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="contacts.csv"');
    $out = fopen('php://output', 'w');
    $cols = csv_columns($config);
    fputcsv($out, $cols, ';', '"', '\\');
    foreach ($contacts as $contact) fputcsv($out, array_values(contact_to_csv_row($contact, $config)), ';', '"', '\\');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_FILES['csv']['tmp_name'])) {
    if ($_FILES['csv']['error'] !== UPLOAD_ERR_OK || filesize($_FILES['csv']['tmp_name']) > 5 * 1024 * 1024) {
        http_response_code(422);
        exit('Invalid CSV upload (maximum 5 MB).');
    }
    $fh = fopen($_FILES['csv']['tmp_name'], 'r');
    $header = fgetcsv($fh, 0, ';', '"', '\\');
    $contacts = load_json('contacts.json', []);
    $byId = [];
    foreach ($contacts as $i => $c) if (!empty($c['id'])) $byId[$c['id']] = $i;
    $count = 0;
    if ($header) {
        while (($values = fgetcsv($fh, 0, ';', '"', '\\')) !== false) {
            if (count($values) > count($header)) {
                http_response_code(422);
                exit('CSV row contains too many columns.');
            }
            $row = array_combine($header, array_pad($values, count($header), ''));
            if (!$row) continue;
            $id = trim($row['id'] ?? '');
            if (!isset($byId[$id]) && in_array($id,array_merge(...array_map('contact_link_keys',array_merge($contacts,reserved_contact_records()))),true)) {
                http_response_code(409);
                exit('Contact ID is reserved by a deleted contact. Restore it from the trash or use a new ID.');
            }
            $existing = ($id !== '' && isset($byId[$id])) ? $contacts[$byId[$id]] : [];
            $contact = csv_row_to_contact($row, $config, $existing);
            if ($id !== '' && isset($byId[$id])) $contacts[$byId[$id]] = $contact;
            else $contacts[] = $contact;
            $count++;
        }
    }
    save_contacts($contacts);
    $message = $count . ' ' . admin_t('imported_contacts', $config);
}
include __DIR__ . '/../includes/header.php';
?>
<h1 class="mb-4"><?= h(admin_t('csv_import_export', $config)) ?></h1>
<?php if ($message): ?><div class="alert alert-success"><?= h($message) ?></div><?php endif; ?>
<div class="card shadow-sm mb-4">
    <div class="card-body">
        <a href="/admin/import_export?export=1" class="btn btn-primary"><i class="bi bi-download"></i> <?= h(admin_t('export_contacts_csv', $config)) ?></a>
    </div>
</div>
<div class="card shadow-sm">
    <div class="card-header"><?= h(admin_t('import_csv', $config)) ?></div>
    <div class="card-body">
        <form method="post" enctype="multipart/form-data"><?= csrf_field() ?>
            <input type="file" name="csv" accept=".csv,text/csv" class="form-control mb-3" required>
            <p class="text-body-secondary small"><?= h(admin_t('csv_import_help', $config)) ?></p>
            <button class="btn btn-success"><i class="bi bi-upload"></i> <?= h(admin_t('start_import', $config)) ?></button>
        </form>
    </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>