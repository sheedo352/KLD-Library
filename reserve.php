<?php
require_once __DIR__ . '/includes/lib.php';
require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { redirect('reservations.php'); }
csrf_check();
$back = 'reservations.php';
if (post('do') === 'cancel') {
    $res = cancel_reservation((int)post('id'));
} else {
    $res = reserve_book((int)post('book_id'));
    if ((int)post('book_id') > 0) { $back = 'book.php?id=' . (int)post('book_id'); }
}
flash($res[0] ? 'ok' : 'err', $res[1]);
redirect($back);
