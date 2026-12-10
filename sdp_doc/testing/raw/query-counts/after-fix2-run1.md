| Page | Status | Time (ms) | Queries | Query time (ms) | Repeated shapes (≥5) |
|---|---:|---:|---:|---:|---|
| parent dashboard | 200 | 374 | 64 | 285 | 12× 5ms @ app/Models/ReportRule.php:72 (12)<br>6× 3ms @ app/Services/AttendanceScoreService.php:92 (5), app/Services/ResultService.php:194 (1)<br>5× 211ms @ app/Services/AttendanceScoreService.php:81 (5) |
| parent attendance | 200 | 361 | 38 | 256 | 8× 8ms @ app/Models/ReportRule.php:72 (8) |
| parent results (Term 3) | 200 | 1438 | 59 | 928 | 22× 525ms @ app/Models/ReportRule.php:72 (22) |
| parent results (current term) | 200 | 304 | 59 | 178 | 22× 25ms @ app/Models/ReportRule.php:72 (22) |
| student dashboard | 200 | 461 | 65 | 361 | 12× 6ms @ app/Models/ReportRule.php:72 (12)<br>6× 44ms @ app/Services/AttendanceScoreService.php:92 (5), app/Services/ResultService.php:194 (1)<br>5× 253ms @ app/Services/AttendanceScoreService.php:81 (5) |
| student attendance | 200 | 279 | 34 | 197 | 8× 3ms @ app/Models/ReportRule.php:72 (8) |
| student results (Term 3) | 200 | 500 | 57 | 141 | 24× 13ms @ app/Models/ReportRule.php:72 (24) |
| teacher dashboard (homeroom) | 200 | 413 | 72 | 311 | 11× 6ms @ app/Models/SystemSetting.php:13 (11)<br>10× 32ms @ app/Models/ReportRule.php:72 (10)<br>5× 63ms @ app/Http/Controllers/Teacher/TeacherDashboardController.php:86 (5)<br>5× 3ms @ app/Http/Controllers/Teacher/TeacherDashboardController.php:36 (5) |
| teacher attendance | 200 | 137 | 26 | 83 | — |
| teacher gradebook (reference) | 200 | 433 | 125 | 275 | 64× 34ms @ app/Models/ReportRule.php:72 (64) |
| registrar dashboard (reference) | 200 | 154 | 17 | 85 | — |
