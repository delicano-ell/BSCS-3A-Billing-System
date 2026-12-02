# BSCS-3A-Billing-System

## Monthly meter-reading tasks

Pending reading tasks are generated for active meters on the first day of each month. Run the scheduler continuously in development with `php artisan schedule:work`. In production, configure the host scheduler to run `php artisan schedule:run` every minute.

Tasks are reminders only; staff must enter the actual meter value before a meter reading is saved or used for billing. To generate the current month's tasks manually, run `php artisan meter-readings:create-monthly-pending`.