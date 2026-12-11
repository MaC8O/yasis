| Page | Status | Time (ms) | Queries | Query time (ms) | Repeated shapes (≥5) |
|---|---:|---:|---:|---:|---|
| parent dashboard | 200 | 2603 | 80 | 119 | 20× 11ms @ app/Models/ReportRule.php:72 (20)<br>10× 12ms @ app/Services/AttendanceScoreService.php:83 (9), app/Services/ResultService.php:194 (1)<br>9× 62ms @ app/Services/AttendanceScoreService.php:79 (9) |
| parent attendance | 200 | 3789 | 54 | 93 | 16× 11ms @ app/Models/ReportRule.php:72 (16)<br>8× 55ms @ app/Services/AttendanceScoreService.php:79 (8)<br>8× 8ms @ app/Services/AttendanceScoreService.php:83 (8) |
| parent results (Term 3) | 200 | 2406 | 63 | 154 | 24× 13ms @ app/Models/ReportRule.php:72 (24) |
| parent results (current term) | 200 | 366 | 63 | 128 | 24× 67ms @ app/Models/ReportRule.php:72 (24) |
| student dashboard | 200 | 3532 | 81 | 170 | 20× 15ms @ app/Models/ReportRule.php:72 (20)<br>10× 9ms @ app/Services/AttendanceScoreService.php:83 (9), app/Services/ResultService.php:194 (1)<br>9× 87ms @ app/Services/AttendanceScoreService.php:79 (9) |
| student attendance | 200 | 3199 | 50 | 133 | 16× 9ms @ app/Models/ReportRule.php:72 (16)<br>8× 92ms @ app/Services/AttendanceScoreService.php:79 (8)<br>8× 10ms @ app/Services/AttendanceScoreService.php:83 (8) |
| student results (Term 3) | 200 | 2067 | 61 | 90 | 26× 14ms @ app/Models/ReportRule.php:72 (26) |
| teacher dashboard (homeroom) | 200 | 1054 | 72 | 302 | 11× 6ms @ app/Models/SystemSetting.php:13 (11)<br>10× 8ms @ app/Models/ReportRule.php:72 (10)<br>5× 39ms @ app/Http/Controllers/Teacher/TeacherDashboardController.php:83 (5)<br>5× 27ms @ app/Http/Controllers/Teacher/TeacherDashboardController.php:36 (5) |
| teacher attendance | 200 | 84 | 26 | 26 | — |
| teacher gradebook (reference) | 200 | 384 | 125 | 145 | 64× 51ms @ app/Models/ReportRule.php:72 (64) |
| registrar dashboard (reference) | 200 | 69 | 17 | 21 | — |
