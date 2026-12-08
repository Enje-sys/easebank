EASE BANK - how to install
1. Copy ALL files and the api folder into C:\xampp\htdocs\easebank\ (replace old ones).
   Keep your own db.php (it is not in this zip) and add these two lines right after <?php :
       mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
       ini_set('display_errors', '0');
2. In phpMyAdmin: click the easebank database > SQL tab > paste the contents of setup_all.sql > Go.
3. Open http://localhost/easebank/
