# النشر والتجهيز

## المتطلبات
- PHP 8.2 أو أحدث مع PDO MySQL وcURL وOpenSSL.
- MySQL 8 / MariaDB حديث.
- HTTPS إلزامي، وDocumentRoot إلى مجلد `public`.
- PHP hosting يدعم rewrite rules. Vercel static hosting وحده لا يشغّل PHP/MySQL؛ انشر API على استضافة PHP/MySQL واربط الواجهة بعنوان API مناسب.

## إعداد قاعدة البيانات
1. أنشئ قاعدة ومستخدم MySQL مستقلين.
2. نفّذ `database/schema.sql`.
3. انسخ `.env.example` إلى `.env` خارج مجلد public، وأدخل بيانات الاتصال ومفتاحاً عشوائياً قوياً.
4. امنع تنزيل `.env` من الويب.

## Google Maps
1. أنشئ مشروعاً في Google Cloud وفعل Billing.
2. فعّل Maps JavaScript API لمفتاح المتصفح، وقيّده بـ HTTP referrers ونطاق الموقع.
3. فعّل Routes API لمفتاح الخادم، وقيّده بـ API restriction، وضعه في `GOOGLE_MAPS_SERVER_KEY`.
4. ضع مفتاح المتصفح في `GOOGLE_MAPS_BROWSER_KEY`. لا ترفع أي مفتاح إلى GitHub.
5. الحساب التقديري للـ ETA يجمع مدة الطريق من Routes API + دقائق التجهيز + دقيقة لكل طلب نشط سابقاً؛ عدّل الإعدادات من جدول delivery_settings.

## تشغيل محلي
من جذر المشروع: `php -S 127.0.0.1:8000 -t public`. لخدمات API يلزم إعداد rewrite في Apache/Nginx أو تشغيل PHP router مناسب؛ في التطوير استخدم `php -S 127.0.0.1:8000 -t public api/index.php` بعد ضبط المسارات أو إعداد VirtualHost.

## ما يلزم قبل الإنتاج
- إنشاء مسارات تسجيل/دخول آمنة وإدارة الجلسات وRBAC، ثم منع API mutations دون صلاحيات.
- إضافة واجهات إدارة CRUD للمنتجات والأقسام والطلبات والموصلين، ورفع الصور إلى تخزين خاص.
- تنفيذ استيراد CSV/XLSX من الخادم مع معاينة وتحقق وتحديث/إضافة داخل transaction.
- إضافة بوابة الدفع المختارة والتحقق من توقيع Webhook. لا تعتبر redirect نجاحاً للدفع.
- ربط OneSignal أو Web Push وإدارة الاشتراكات.
- إعداد النسخ الاحتياطي والمراقبة وRate limiting وسياسة الخصوصية والشروط.
- إضافة اختبارات آلية، واختبار على staging ببيانات وهمية قبل نقل أي بيانات إنتاجية.

## واجهة الدفع
ملف `app/Services/PaymentGateway.php` هو نقطة الربط. لا يوجد مزود دفع نشط حالياً.
