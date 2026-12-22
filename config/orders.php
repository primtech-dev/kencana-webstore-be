<?php

return [
    // Order yang sudah lunas/diproses tapi belum dikirim lebih lama dari ini dianggap terlambat.
    'sla_hours' => (int) env('ORDER_SLA_HOURS', 3),

    // Interval polling notifikasi order di backoffice (detik).
    'alert_poll_seconds' => (int) env('ORDER_ALERT_POLL_SECONDS', 30),

    // Pengingat WhatsApp untuk order terlambat: jeda antar pengingat (jam; default = SLA), maksimum per order,
    // dan jendela jam kirim (zona waktu aplikasi) agar admin tidak dibangunkan tengah malam.
    'remind_repeat_hours' => (int) env('ORDER_REMIND_REPEAT_HOURS', 0),
    'remind_max' => (int) env('ORDER_REMIND_MAX', 3),
    'remind_window' => env('ORDER_REMIND_WINDOW', '07:00-21:00'),
];
