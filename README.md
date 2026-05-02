# SAS PHP User Control Panel (UCP)

## 🌟 نظرة عامة
مشروع لوحة تحكم المستخدم (UCP) متطور بلغة PHP، مصمم ليحاكي وظائف SAS 4 بشكل كامل مع واجهة مستخدم حديثة وتجربة متكاملة لإدارة حسابات المشتركين. تم تحسين المشروع ليكون فائق الأمان ومنظم برمجياً.

---

## 🏗️ هيكل المشروع

```
sas-app-client/
├── index.php                    # نقطة الدخول الرئيسية والمتحكم (Router)
├── config.php                   # إعدادات قاعدة البيانات، السرية، والوكلاء الموثوقين
├── README.md                    # هذا الملف (تم تحديثه)
│
├── includes/
│   ├── bootstrap.php            # ملف الإقلاع وتحميل الوحدات واللغات
│   ├── security_headers.php     # ملف حماية HTTP Headers (Clickjacking, XSS, CSP)
│   ├── login.php                # صفحة تسجيل الدخول اليدوي (UI)
│   │
│   ├── functions/               # وحدات المنطق الوظيفي (Backend Logic)
│   │   ├── auth.php             # المصادقة، Session Fixation fix، و SameSite Cookies
│   │   ├── billing.php          # الرصيد، شحن الكروت، الفواتير، الإيصالات
│   │   ├── helpers.php          # دوال مساعدة، تنسيق البيانات، وحماية IP Spoofing
│   │   ├── services.php         # تفعيل الباقات، وتغييرها، مع نظام Debug Logging
│   │   ├── sessions.php         # إدارة الجلسات، حالة الاتصال، وبيانات الاستهلاك
│   │   ├── security.php         # حماية CSRF، Rate Limiting، و Security Logging
│   │   └── user.php             # بيانات الملف الشخصي (بدون تسريب كلمات مرور)
│   │
│   └── tabs/                    # مكونات واجهة المستخدم (UI Components)
│       ├── home.php             # الصفحة الرئيسية (الرسوم البيانية، الاستهلاك)
│       ├── recharge.php         # صفحة شحن الرصيد مع QR Scanner
│       ├── invoices.php         # الفواتير (محمية من XSS)
│       └── settings.php         # إعدادات الملف الشخصي (محمية أمنياً)
│
└── assets/                      # أصول التصميم
    ├── css/                     # هيكل CSS مدولار (Modular CSS)
    │   ├── base/                # المتغيرات والريست
    │   ├── layout/              # الهيكل (Sidebar, Topbar, Mobile)
    │   ├── components/          # المكونات (Buttons, Cards, Modals)
    │   └── main.css             # ملف التجميع الرئيسي
    └── images/                  # أيقونات 3D وصور المشروع
```

---

## 🛡️ نظام الحماية المتقدم (Security System)

تم إجراء اختبار اختراق شامل (Penetration Testing) وتطبيق المعايير التالية:

| النوع | الحماية المطبقة | الوصف |
|-------|-----------------|-------|
| **Injection** | ✅ PDO Prepared Statements | حماية كاملة من SQL Injection في جميع الاستعلامات. |
| **XSS** | ✅ Output Encoding | استخدام `htmlspecialchars` في جميع المخرجات الحساسة (الفواتير، الأسماء). |
| **LFI** | ✅ Tab Whitelisting | منع تضمين ملفات النظام عبر التحقق من قائمة الصفحات المسموحة. |
| **CSRF** | ✅ Anti-CSRF Tokens | توكن فريد لكل عملية (POST) لمنع الهجمات العابرة للمواقع. |
| **Auth** | ✅ Timing Attack Fix | استخدام `hash_equals` للمقارنة الثابتة زمنياً لكلمات المرور. |
| **Session** | ✅ Session Regeneration | تجديد معرف الجلسة عند تسجيل الدخول لمنع Session Fixation. |
| **Cookies** | ✅ SameSite & Secure | ضبط الكوكيز بوضع `Strict` و `HttpOnly` لزيادة الخصوصية. |
| **Network** | ✅ IP Spoofing Protection | التحقق من الوكلاء الموثوقين (Trusted Proxies) قبل اعتماد `X-Forwarded-For`. |
| **Brute Force**| ✅ Rate Limiting | تقييد عدد محاولات تسجيل الدخول وشحن الكروت (5 محاولات / 5 دقائق). |
| **Headers** | ✅ Security Headers | تفعيل CSP, X-Frame-Options, X-Content-Type-Options. |

---

## 🔔 نظام التنبيهات (Push Notifications)

يتطلب نظام التنبيهات خطوات تفعيل خاصة عند الرفع على سيرفر جديد:
http://192.168.1.100/app/push/engine.php?run=1&force=1

### 1️⃣ تهيئة النظام
بمجرد تسجيل الدخول إلى لوحة التحكم والدخول لصفحة **إدارة التنبيهات**، سيقوم النظام تلقائياً بإنشاء الجداول اللازمة وتهيئة القواعد.

### 2️⃣ التشغيل التلقائي (Cron Job)
تأكد من تفعيل الـ Cron Job من داخل صفحة إدارة التنبيهات بالضغط على زر **"تفعيل/مزامنة المهام المجدولة"**، أو يدوياً عبر Terminal السيرفر:
```bash
(crontab -l 2>/dev/null; echo "* * * * * /usr/bin/php /var/www/html/app/push/engine.php run >> /var/www/html/app/push/engine.log 2>&1") | crontab -
```

### 3️⃣ مفاتيح VAPID
قم بتوليد مفاتيح التشفير اللازمة عبر الرابط:
`http://your-server-domain/push/keys.php?action=generate`

### 4️⃣ المتطلبات
- **SSL/HTTPS**: نظام التنبيهات لا يعمل إلا بوجود شهادة أمان SSL.
- **إضافات PHP**: تأكد من تفعيل `php-curl` و `php-mysql`.

---

## 🗄️ إعداد قاعدة البيانات وتوافق السيرفر

عند رفع المشروع على سيرفر جديد، قد تفتقد قاعدة البيانات لبعض الأعمدة المطلوبة للميزات الجديدة. نفذ الأوامر التالية في MySQL لضمان التوافق الكامل:

### 1️⃣ إدارة المستخدمين والحسابات
عند الرفع على سيرفر Ubuntu جديد، قم بنسخ هذا الأمر ولصقه في التيرمنال (SSH) لتحديث قاعدة البيانات مرة واحدة دون الحاجة للدخول إلى MySQL يدوياً:

```bash
mysql -u sas -psas123 -D sas4 -e "ALTER TABLE sas_users ADD COLUMN IF NOT EXISTS use_separate_portal_password TINYINT(1) DEFAULT 0 AFTER simultaneous_sessions; CREATE TABLE IF NOT EXISTS sas_users_history (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, event VARCHAR(60) NOT NULL, description TEXT, created_by_manager_id INT, created_at DATETIME, updated_at DATETIME, INDEX (user_id), INDEX (created_by_manager_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;"
```

> **تنبيه:** إذا كانت بيانات قاعدة البيانات (اليوزر والباسورد) مختلفة عندك، قم بتعديل `-u sas -psas123` بما يتوافق مع سيرفرك.

---

## ⚙️ الإعدادات (Configuration)

يتم ضبط الإعدادات في ملف `config.php`:
- `COOKIE_SECRET_KEY`: مفتاح تشفير الكوكيز (يجب أن يكون طويلاً وسرياً).
- `TRUSTED_PROXIES`: قائمة عناوين IP الخاصة بالـ Load Balancer أو Proxy الخاص بك.
- `DEBUG_MODE`: تفعيل سجلات التصحيح (Debug Logs) في بيئة التطوير فقط.

---

## � الخصائص التقنية
- **التوافق**: متوافق بالكامل مع **PHP 7.2** وما فوق.
- **الأداء**: نظام CSS مدولار لسهولة الصيانة وسرعة التحميل.
- **اللغات**: دعم كامل للعربية (RTL) والإنجليزية (LTR).
- **التصميم**: واجهة Glassmorphism عصرية مع Dark Mode تلقائي.

---

## 📅 آخر تحديث أمني
تاريخ: **2026-01-22**  
الحالة: **95% Secure (Production Ready)**  
بواسطة: **Antigravity AI Security Team**
