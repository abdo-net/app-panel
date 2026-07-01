# دليل تثبيت نظام متابعة خطوط WE على Ubuntu 18.04

هذا الدليل يحتوي على الخطوات الصحيحة والمجربة لتشغيل نظام الـ Scraping بنجاح على سيرفر Ubuntu 18.04، متجاوزاً مشاكل الشهادات (SSL) وتضارب نسخ الـ Node.js والـ GLIBC.

## 1. تحديث شهادات النظام (SSL Fix)
لضمان نجاح تحميل الملفات من المواقع الرسمية:
```bash
sudo apt-get update
sudo apt-get install --reinstall ca-certificates -y
```

## 2. تثبيت مدير إصدارات نود (NVM)
هذا هو الخيار الأضمن لتجنب تضارب الحزم في Ubuntu 18:
```bash
curl -o- https://raw.githubusercontent.com/nvm-sh/nvm/v0.39.5/install.sh | bash

# تفعيل NVM في الجلسة الحالية
export NVM_DIR="$HOME/.nvm"
[ -s "$NVM_DIR/nvm.sh" ] && \. "$NVM_DIR/nvm.sh"

# لجعل NVM يعمل بشكل دائم بعد إعادة الاتصال (مهم جداً لـ PM2)
echo 'export NVM_DIR="$HOME/.nvm"' >> ~/.bashrc
echo '[ -s "$NVM_DIR/nvm.sh" ] && \. "$NVM_DIR/nvm.sh"' >> ~/.bashrc
source ~/.bashrc
```

## 3. تثبيت Node.js v14
نسخة v14 هي النسخة المستقرة التي تعمل بدون مشاكل GLIBC على Ubuntu 18:
```bash
nvm install 14
node -v # يجب أن يظهر v14.x.x
npm -v  # يجب أن يظهر 6.x.x
```

## 4. تثبيت مكتبات النظام لـ Puppeteer
يحتاج المتصفح (Chromium) لهذه المكتبات لكي يعمل في وضع الـ Headless:
```bash
sudo apt-get install -y libgbm-dev gconf-service libasound2 libatk1.0-0 libc6 libcairo2 libcups2 libdbus-1-3 libexpat1 libfontconfig1 libgcc1 libgconf-2-4 libgdk-pixbuf2.0-0 libglib2.0-0 libgtk-3-0 libnspr4 libpango-1.0-0 libpangocairo-1.0-0 libstdc++6 libx11-6 libx11-xcb1 libxcb1 libxcomposite1 libxcursor1 libxdamage1 libxext6 libxfixes3 libxi6 libxrandr2 libxrender1 libxss1 libxtst6 ca-certificates fonts-liberation libappindicator1 libnss3 lsb-release xdg-utils wget
```

## 5. إعداد المشروع والتشغيل
انتقل لمجلد الـ Scraper وقم بتثبيت المكتبات الأساسية فقط (النسخة الجديدة تعمل بدون مكتبات كوكيز خارجية):
```bash
cd /var/www/html/app/panel/we-scraper

# جلب التعديلات الجديدة (تأكد من نقل ملف scraper.js وملف package.json الجديد)
# ثم تنظيف الكاش وتثبيت المكتبات المطلوبة فقط
npm cache clean --force
npm install axios luxon
```

## 6. تشغيل الخدمة عبر PM2
```bash
# تثبيت PM2 (إذا لم يكن مثبتاً)
npm install -g pm2

# تشغيل الخدمة أو إعادة تشغيلها لتطبيق التعديلات الجديدة
pm2 restart we-scraper || pm2 start server.js --name "we-scraper"

# حفظ الحالة لتعمل تلقائياً عند إعادة تشغيل السيرفر
pm2 save
```

## 7. التأكد من حالة الخدمة
```bash
pm2 status
pm2 logs we-scraper
```
يجب أن تظهر الحالة **online**. في اللوجات (logs)، ستلاحظ أن السكرابر الآن يستخدم "API scrape" بدلاً من "Puppeteer".

## 8. حل مشكلة انتهاء شهادات الـ SSL (CERT_HAS_EXPIRED)
إذا واجهت خطأ `CERT_HAS_EXPIRED` عند تشغيل `npm install` على Ubuntu 18، فهذا بسبب قدم شهادات النظام. يمكنك حلها بالأمر التالي:
```bash
# إيقاف التحقق المشدد من الشهادات في npm مؤقتاً
npm config set strict-ssl false

# ثم أعد محاولة التثبيت
npm install tough-cookie axios-cookiejar-support axios luxon

# بعد الانتهاء، يفضل إعادة التفعيل (اختياري)
npm config set strict-ssl true
```

## 9. حل مشكلة الـ DNS (EAI_AGAIN)
إذا ظهر لك خطأ `EAI_AGAIN my.te.eg` في اللوجات، فهذا يعني أن السيرفر غير قادر على تحويل اسم الموقع إلى IP. الحل هو استخدام DNS جوجل:
```bash
# تعديل ملف الـ DNS
sudo nano /etc/resolv.conf

# أضف السطور التالية في بداية الملف:
nameserver 8.8.8.8
nameserver 8.8.4.4

# ثم قم بحفظ الملف وجرب تشغيل السكرابر مرة أخرى
pm2 restart we-scraper
```

## 10. إعداد قاعدة البيانات
يجب إنشاء جدول الحسابات لتتمكن من إضافة خطوط WE:

1. **الخيار الأول: عبر المتصفح (الأسهل):**
قم بزيارة الرابط التالي في متصفحك:
`http://YOUR_SERVER_IP/panel/migrate_db.php`
ستظهر رسالة تؤكد إنشاء الجدول أو تحديثه.

2. **الخيار الثاني: عبر سطر الأوامر (MySQL):**
```bash
mysql -u sas -p sas4 < /var/www/html/app/panel/we_accounts.sql
```

---
**ملاحظة هامة**: تأكد من أنك تستخدم النسخة الأخيرة من الكود التي تحتوي على `timeout: 60000` (60 ثانية) للتعامل مع بطء استجابة سيرفرات WE.
