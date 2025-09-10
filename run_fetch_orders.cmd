@echo off
cd /d C:\xampp\htdocs\bling_tabela\cron
"C:\xampp\php\php.exe" fetch_orders.php >> C:\xampp\htdocs\bling_tabela\storage\logs\fetch_orders_scheduled.log 2>&1

