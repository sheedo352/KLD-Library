<?php
require_once __DIR__ . '/includes/lib.php';
require_admin();
$rows = all('SELECT * FROM activity_log ORDER BY log_id DESC LIMIT 500');
page_header('Activity Log', 'activity');
?>
<p class="text-muted">The newest 500 actions. This list cannot be edited.</p>
<div class="card-box table-wrap">
<table class="table js-table align-middle">
    <thead><tr><th>When</th><th>Who</th><th>Action</th><th>Details</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r) { ?>
        <tr><td class="text-nowrap"><?php echo e(date('M j, Y g:i A', strtotime($r['created_at']))); ?></td><td><?php echo e($r['actor_name']); ?></td>
            <td><span class="badge text-bg-light border"><?php echo e($r['action']); ?></span></td><td><?php echo e($r['details']); ?></td></tr>
    <?php } ?>
    <?php if (!$rows) { ?><tr><td colspan="4" class="text-center text-muted py-4">Nothing recorded yet.</td></tr><?php } ?>
    </tbody>
</table>
</div>
<?php page_footer();
