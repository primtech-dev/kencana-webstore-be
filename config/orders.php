<?php

return [
    // Order yang sudah lunas/diproses tapi belum dikirim lebih lama dari ini dianggap terlambat.
    'sla_hours' => (int) env('ORDER_SLA_HOURS', 3),

    // Interval polling notifikasi order di backoffice (detik).
    'alert_poll_seconds' => (int) env('ORDER_ALERT_POLL_SECONDS', 30),
];
