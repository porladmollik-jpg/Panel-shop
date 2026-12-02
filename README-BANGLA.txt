LalBox shared upload fix

১) app-hub.html এবং api.php একই hosting folder-এ upload করুন।
২) data এবং uploads folder-ও upload করুন। uploads/apps, uploads/videos, uploads/logos folder থাকতে হবে।
৩) Hosting-এ PHP 7.4+ / 8.x চালু থাকতে হবে।
৪) data ও uploads folder-এ write permission থাকতে হবে (সাধারণত 755; কাজ না করলে hosting-এর file manager থেকে permission ঠিক করুন)।
৫) Website খুলে Admin Login করুন। প্রথমবারের default password: hamim8292
৬) Admin > Add App > APK নির্বাচন > Add App। এখন APK server-এ save হবে এবং সব user দেখতে/ডাউনলোড করতে পারবে।
৭) Settings থেকে admin password বদলে দিন।

মূল সমস্যার কারণ: আগের HTML localStorage/IndexedDB ব্যবহার করত, তাই upload শুধু যে browser-এ করা হয়েছে সেই browser-এ থাকত। এই version server-side PHP + JSON data + uploads ব্যবহার করে।

নোট: আপনার hosting যদি PHP support না করে, এই package চলবে না; PHP-enabled hosting বা Node.js backend লাগবে।
