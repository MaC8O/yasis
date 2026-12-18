<?php

namespace Tests\Feature;

use App\Models\GradeLevel;
use App\Models\Section;
use App\Support\NavActive;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Concerns\SeedsCoreData;
use Tests\TestCase;

/**
 * Sidebar PR A: exactly one current menu item, also on an item's sub-pages, in all nine portals;
 * the current item's look; the sidebar keeps its scroll position across pages (the script's hooks).
 */
class SidebarNavTest extends TestCase
{
    use RefreshDatabase, SeedsCoreData;

    private const PORTALS = ['admin', 'principal', 'vp_academic', 'registrar', 'teacher', 'treasurer', 'hr_office', 'guardian', 'student'];

    /** The current items in the main menu of a page: [route => label]. */
    private function current(string $html): array
    {
        preg_match('/<nav class="[^"]*" aria-label="Main">(.*?)<\/nav>/s', $html, $nav);
        preg_match_all('/<a [^>]*aria-current="page"[^>]*>.*?<span class="truncate">([^<]+)<\/span>/s', $nav[1] ?? '', $m);

        return array_map('trim', $m[1]);
    }

    public function test_the_most_specific_item_wins(): void
    {
        $items = [['route' => 'report-cards.index'], ['route' => 'report-cards.attendance'], ['route' => 'behavior.index'], ['route' => 'behavior.cases.index'], ['route' => 'my-attendance']];
        $this->assertSame('report-cards.index', NavActive::pick($items, 'report-cards.index'));
        $this->assertSame('report-cards.attendance', NavActive::pick($items, 'report-cards.attendance'));
        $this->assertSame('report-cards.index', NavActive::pick($items, 'report-cards.show'));
        $this->assertSame('behavior.cases.index', NavActive::pick($items, 'behavior.cases.show'));
        $this->assertSame('behavior.index', NavActive::pick($items, 'behavior.store'));
        $this->assertSame('my-attendance', NavActive::pick($items, 'my-attendance'));
        $this->assertNull(NavActive::pick($items, 'profile.edit'));
        $this->assertNull(NavActive::pick($items, 'my-attendance-other'));
        $this->assertNull(NavActive::pick($items, null));
    }

    public function test_in_every_portal_each_item_lights_itself_and_its_sub_pages_light_one_item(): void
    {
        $get = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => in_array('GET', $r->methods(), true) && $r->getName())->map->getName()->values();
        $pages = 0;
        foreach (self::PORTALS as $portal) {
            $items = config("portal_nav.$portal.items");
            $routes = array_column($items, 'route');
            $this->assertSame($routes, array_values(array_unique($routes)), "$portal: a route twice in the menu");
            foreach ($routes as $route) {
                $this->assertTrue(Route::has($route), "$portal: $route");
                $this->assertSame($route, NavActive::pick($items, $route), "$portal: $route doesn't light itself");
                if (! str_ends_with($route, '.index')) {
                    continue;
                }
                // Every page of a list item's family lights an item of this menu (itself or a more specific one).
                $family = substr($route, 0, -6);
                foreach ($get->filter(fn ($n) => str_starts_with($n, $family.'.')) as $page) {
                    $picked = NavActive::pick($items, $page);
                    $this->assertNotNull($picked, "$portal: $page lights nothing");
                    $this->assertGreaterThanOrEqual(NavActive::score($route, $page), NavActive::score($picked, $page));
                    $pages++;
                }
            }
        }
        $this->assertGreaterThan(150, $pages);
    }

    public function test_sub_pages_light_their_menu_item_once_with_the_new_look(): void
    {
        $this->seedRoles();
        $department = $this->seedDepartment();
        $term = $this->seedAcademicCalendar();
        $admin = $this->makeStaff('admin', 'Admin', 'admin@test.local');
        $registrar = $this->makeStaff('registrar', 'Registrar', 'registrar@test.local');
        $principal = $this->makeStaff('principal', 'Principal', 'principal@test.local');
        $level = GradeLevel::where('code', '10')->sole();
        $tenA = Section::create(['academic_year_id' => $term->academic_year_id, 'department_id' => $department->id, 'grade_level_id' => $level->id,
            'letter' => 'A', 'name' => Section::buildName($level->name, 'A')]);

        foreach ([
            [$admin, "/admin/users/{$registrar->user->id}/edit", 'User Management'],
            [$admin, '/admin/users', 'User Management'],
            [$registrar, "/registrar/timetables/{$tenA->id}", 'Timetables'],
            [$registrar, "/registrar/tracks/{$tenA->id}", 'Tracks'],
            [$principal, '/report-cards/attendance', 'Attendance Check'],
            [$principal, '/report-cards', 'Report Cards'],
        ] as [$staff, $url, $label]) {
            $html = $this->actingAs($staff->user)->get($url)->assertOk()->getContent();
            $this->assertSame([$label], $this->current($html), $url);
            $this->assertMatchesRegularExpression('/aria-current="page"\s+data-nav-item\s+class="[^"]*before:bg-gold[^"]*">/s', $html, $url);
        }

        // My notifications (below the menu) lights itself and nothing in the menu; Help lights only Help.
        $html = $this->actingAs($admin->user)->get(route('notifications.index'))->assertOk()->getContent();
        $this->assertSame([], $this->current($html));
        $this->assertMatchesRegularExpression('/aria-current="page"\s+class="group mt-4[^"]*before:bg-gold/s', $html);
        $this->assertSame(['Help'], $this->current($this->actingAs($admin->user)->get(\App\Http\Controllers\HelpController::urlFor('admin'))->assertOk()->getContent()));
    }

    public function test_the_sidebar_keeps_its_place_for_each_portal(): void
    {
        $this->seedRoles();
        $this->seedAcademicCalendar();
        $registrar = $this->makeStaff('registrar', 'Registrar', 'registrar@test.local');
        $html = $this->actingAs($registrar->user)->get('/registrar/dashboard')->assertOk()->getContent();
        $this->assertStringContainsString('<aside id="app-sidebar" data-sidebar-key="isms.sidebar.registrar"', $html);
        // The position is put back right after the sidebar, before the page is drawn, and kept on leaving.
        $this->assertMatchesRegularExpression('/<\/aside>\s*.*?<script>.*?sessionStorage\.getItem\(key\).*?bar\.scrollTop = .*?addEventListener\(\'pagehide\', keep\)/s', $html);
    }
}
