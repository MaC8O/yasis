| Page | Status | Time (ms) | Queries | Query time (ms) | Repeated shapes (≥5) |
|---|---:|---:|---:|---:|---|
| parent dashboard | 200 | 313 | 64 | 232 | 12× 5ms @ app/Models/ReportRule.php:72 (12)<br>6× 5ms @ app/Services/AttendanceScoreService.php:92 (5), app/Services/ResultService.php:194 (1)<br>5× 178ms @ app/Services/AttendanceScoreService.php:81 (5) |
| parent attendance | 200 | 213 | 38 | 135 | 8× 3ms @ app/Models/ReportRule.php:72 (8) |
| parent results (Term 3) | 200 | 334 | 59 | 88 | 22× 9ms @ app/Models/ReportRule.php:72 (22) |
| parent results (current term) | 200 | 274 | 59 | 217 | 22× 9ms @ app/Models/ReportRule.php:72 (22) |
| student dashboard | 200 | 237 | 65 | 163 | 12× 5ms @ app/Models/ReportRule.php:72 (12)<br>6× 3ms @ app/Services/AttendanceScoreService.php:92 (5), app/Services/ResultService.php:194 (1)<br>5× 123ms @ app/Services/AttendanceScoreService.php:81 (5) |
| student attendance | 200 | 194 | 34 | 133 | 8× 2ms @ app/Models/ReportRule.php:72 (8) |
| student results (Term 3) | 200 | 361 | 57 | 60 | 24× 14ms @ app/Models/ReportRule.php:72 (24) |
| teacher dashboard (homeroom) | 200 | 253 | 72 | 188 | 11× 4ms @ app/Models/SystemSetting.php:13 (11)<br>10× 5ms @ app/Models/ReportRule.php:72 (10)<br>5× 32ms @ app/Http/Controllers/Teacher/TeacherDashboardController.php:86 (5)<br>5× 5ms @ app/Http/Controllers/Teacher/TeacherDashboardController.php:36 (5) |
| teacher attendance | 200 | 161 | 26 | 130 | — |
| teacher gradebook (reference) | 200 | 364 | 125 | 265 | 64× 30ms @ app/Models/ReportRule.php:72 (64) |
| registrar dashboard (reference) | 200 | 98 | 17 | 65 | — |
