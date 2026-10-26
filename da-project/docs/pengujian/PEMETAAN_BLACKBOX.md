# Pemetaan skenario blackbox Bab 3 ke kode

40 ID BB adalah skenario penelitian. Jumlah metode/data set PHPUnit berbeda. Tidak semua langkah manual dianggap sudah dilaksanakan hanya karena tes otomatis lulus. Nama metode berikut dapat berupa awalan unik; jalankan dengan --filter awalan tersebut. Referensi suite penuh dijalankan dengan phpunit.xml, bukan hanya phpunit.blackbox.xml.

| ID | Kode pemeriksaan | Cakupan dan bagian manual |
|---|---|---|
| BB01 | `BlackBoxTest::test_01` | Halaman dan respons otomatis; inspeksi visual nyata tetap dicatat. |
| BB02 | `CustomerVerificationTest::test_registration_sends_email_and_whatsapp; WhatsAppOtpTest::test_bb05_bb07` | Otomatis; pesan masuk nyata manual. |
| BB03 | `CustomerVerificationTest::test_mismatched_password_confirmation; test_missing_confirmation` | Otomatis. |
| BB04 | `CustomerVerificationTest::test_duplicate_email_and_invalid_phone` | Otomatis. |
| BB05 | `WhatsAppOtpTest::test_bb05_bb07; CustomerVerificationTest::test_duplicate_email_and_invalid_phone` | Otomatis dengan empat format nomor. |
| BB06 | `CustomerVerificationTest::test_email_alone_keeps_account_blocked` | Validasi OTP otomatis; pengiriman email nyata manual. |
| BB07 | `WhatsAppOtpTest::test_bb05_bb07; test_bb08_bb09_bb10` | Payload dan verifikasi otomatis; penerimaan WhatsApp nyata manual. |
| BB08 | `WhatsAppOtpTest::test_bb08_bb09_bb10` | Dua urutan verifikasi melalui data provider. |
| BB09 | `WhatsAppOtpTest::test_bb08_bb09_bb10; CustomerVerificationTest::test_unverified_customer_cannot_checkout` | Otomatis. |
| BB10 | `WhatsAppOtpTest::test_bb08_bb09_bb10` | Otomatis. |
| BB11 | `WhatsAppOtpTest::test_bb11; CustomerVerificationTest::test_five_wrong_attempts` | Otomatis kedua kanal. |
| BB12 | `WhatsAppOtpTest::test_bb12; CustomerVerificationTest::test_expired_email_code` | Otomatis termasuk tepat batas 10 menit. |
| BB13 | `WhatsAppOtpTest::test_bb13; CustomerVerificationTest::test_expired_and_consumed_codes; test_codes_cannot_verify_another_account` | Otomatis. |
| BB14 | `WhatsAppOtpTest::test_bb14_bb15; CustomerVerificationTest::test_resend_enforces_cooldown` | Otomatis kedua kanal. |
| BB15 | `WhatsAppOtpTest::test_bb14_bb15; CustomerVerificationTest::test_resend_enforces_cooldown` | Otomatis kedua kanal. |
| BB16 | `WhatsAppOtpTest::test_bb16; CustomerVerificationTest::test_resend_limit_survives_new_challenges` | Otomatis akun, tujuan dan pemisahan kanal. |
| BB17 | `WhatsAppOtpTest::test_bb17; CustomerVerificationTest::test_delivery_failure; test_log_mailer` | Otomatis respons provider/timeout/SMTP; kondisi provider nyata manual. |
| BB18 | `CustomerVerificationTest::test_contact_change_requires_password; test_correcting_pending_contact` | Otomatis. |
| BB19 | `WhatsAppOtpTest::test_bb19; CustomerVerificationTest::test_phone_change_does_not_revoke_email` | Otomatis. |
| BB20 | `WhatsAppOtpTest::test_bb20` | Otomatis akun lama. |
| BB21 | `BlackBoxTest::test_10; AdminTest::test_non_admin_user` | Tamu pada suite blackbox; non-admin pada suite penuh. |
| BB22 | `CustomerVerificationTest::test_customer_history_is_scoped` | Otomatis pemisahan pesanan akun; booking ikut pemeriksaan riwayat manual. |
| BB23 | `BlackBoxTest::test_02; test_04; ErpWorkflowTest::test_booking_respects_shop_hours` | Suite blackbox dan suite penuh. |
| BB24 | `BlackBoxTest::test_03; ErpWorkflowTest::test_booking_duration_overlap` | Suite blackbox dan suite penuh. |
| BB25 | `BlackBoxTest::test_05; ErpWorkflowTest::test_booking_immediately_creates_transaction` | Suite blackbox dan suite penuh. |
| BB26 | `BlackBoxTest::test_06; ErpWorkflowTest::test_admin_cannot_create_a_booking_that_conflicts` | Suite blackbox dan suite penuh. |
| BB27 | `BlackBoxTest::test_07; test_08; BarbershopTest::test_order_total_is_calculated` | Suite blackbox dan suite penuh. |
| BB28 | `BlackBoxTest::test_13; PosTest` | Suite blackbox dan suite penuh. |
| BB29 | `PaymentDepositWorkflowTest::test_unpaid_bookings_may_overlap_but_first_deposit_locks_the_slot` | Suite penuh. |
| BB30 | `BlackBoxTest::test_09; ErpWorkflowTest::test_cash_confirmation_is_idempotent` | Suite blackbox dan suite penuh. |
| BB31 | `ErpWorkflowTest::test_an_expired_product_payment_restores_stock_only_once; test_expired_booking_releases_the_slot` | Suite penuh; skenario pembatalan operasional manual mengikuti kebijakan. |
| BB32 | `BlackBoxTest::test_14; test_15; test_16; AdminTest::test_admin_can_upload_barber_and_gallery_photos` | CRUD dan unggahan valid otomatis; unggahan tidak valid manual pada versi ini. |
| BB33 | `CapsterDetailTest::test_summary_covers_all_pages_and_list_has_detail_link_on_both_aliases` | Otomatis. |
| BB34 | `CapsterDetailTest::test_summary_counts_only_this_capsters_completed_services; CapsterDatePeriodTest::test_bb34` | Otomatis kuantitas, produk, capster lain, status dan booking tanpa hitung ganda. |
| BB35 | `CapsterDatePeriodTest::test_bb35_ui; test_bb35_bb36_period` | Otomatis bentuk formulir dan batas hari. |
| BB36 | `CapsterDatePeriodTest::test_bb35_bb36_period; CapsterDetailTest::test_today_month_and_year` | Otomatis bulan, tahun, kabisat dan akhir eksklusif. |
| BB37 | `CapsterDatePeriodTest::test_bb37; CapsterDetailTest::test_invalid_period_inputs` | Otomatis. |
| BB38 | `CapsterDetailTest::test_sorting_changes_order; test_invalid_sort; CapsterDatePeriodTest::test_bb38` | Otomatis urutan numerik, fallback, tautan dan paginasi; persepsi UI manual. |
| BB39 | `CapsterDetailTest::test_details_are_restricted_to_admins; test_empty_history_and_missing_capster` | Otomatis. |
| BB40 | `CustomerVerificationTest::test_bb40` | Otomatis. |
