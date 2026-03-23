@echo off
echo Setting up BankSaaS Platform...

REM Create necessary directories
if not exist vendor mkdir vendor
if not exist storage mkdir storage
if not exist storage\framework mkdir storage\framework
if not exist storage\framework\cache mkdir storage\framework\cache
if not exist storage\framework\sessions mkdir storage\framework\sessions
if not exist storage\framework\views mkdir storage\framework\views
if not exist storage\logs mkdir storage\logs
if not exist bootstrap\cache mkdir bootstrap\cache

REM Install composer dependencies
echo Installing PHP dependencies...
composer install --no-dev --optimize-autoloader

REM Generate application key
echo Generating application key...
php artisan key:generate

REM Create storage link
echo Creating storage link...
php artisan storage:link

REM Run database migrations
echo Running database migrations...
php artisan migrate

REM Seed database (optional)
echo Seeding database...
php artisan db:seed

REM Clear caches
echo Clearing caches...
php artisan cache:clear
php artisan config:clear
php artisan route:clear
php artisan view:clear

echo Setup complete!
echo.
echo To start the development server, run:
echo php artisan serve
echo.
echo Then visit: http://localhost:8000
echo.
echo Default admin login:
echo Email: admin@banksaas.com
echo Password: password123
pause
