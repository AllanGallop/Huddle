<?php

namespace Tests\Feature\Projects;

use App\Livewire\Projects\Index as ProjectsIndex;
use App\Livewire\Projects\Show as ProjectsShow;
use App\Models\Project;
use App\Models\ProjectComment;
use App\Models\ProjectImage;
use App\Models\ProjectVolunteer;
use App\Models\User;
use App\Services\UserDataErasureService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ProjectSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function createImageFixture(Project $project): ProjectImage
    {
        Storage::fake('local');

        $path = 'projects/'.$project->id.'/fixture.jpg';
        Storage::disk('local')->put($path, 'fake-image-content');

        return ProjectImage::create([
            'project_id' => $project->id,
            'image_url' => $path,
            'disk' => 'local',
        ]);
    }

    protected function createProjectFor(User $owner): Project
    {
        return Project::create([
            'name' => 'Secure project',
            'description' => 'Description',
            'created_by' => $owner->id,
            'leader_id' => $owner->id,
            'volunteer_required' => false,
            'project_status' => 'outstanding',
        ]);
    }

    public function test_guest_cannot_view_project_image(): void
    {
        $owner = User::factory()->create();
        $project = $this->createProjectFor($owner);
        $image = $this->createImageFixture($project);

        $this->get(route('projects.image', ['project' => $project, 'projectImage' => $image]))
            ->assertRedirect(route('login'));
    }

    public function test_authenticated_user_can_view_project_image(): void
    {
        $owner = User::factory()->create();
        $viewer = User::factory()->create();
        $project = $this->createProjectFor($owner);
        $image = $this->createImageFixture($project);

        $this->actingAs($viewer)
            ->get(route('projects.image', ['project' => $project, 'projectImage' => $image]))
            ->assertOk();
    }

    public function test_non_manager_cannot_upload_project_image(): void
    {
        Storage::fake('local');

        $owner = User::factory()->create();
        $other = User::factory()->create();
        $project = $this->createProjectFor($owner);

        Livewire::actingAs($other)
            ->test(ProjectsShow::class, ['project' => $project])
            ->set('photo', UploadedFile::fake()->create('intrusion.jpg', 100, 'image/jpeg'))
            ->assertForbidden();

        $this->assertDatabaseCount('project_images', 0);
    }

    public function test_project_manager_can_upload_and_recall_image(): void
    {
        Storage::fake('local');

        $owner = User::factory()->create();
        $project = $this->createProjectFor($owner);

        Livewire::actingAs($owner)
            ->test(ProjectsShow::class, ['project' => $project])
            ->set('photo', UploadedFile::fake()->create('site-photo.jpg', 100, 'image/jpeg'))
            ->assertHasNoErrors();

        $image = ProjectImage::query()->first();

        $this->assertNotNull($image);
        $this->assertSame('local', $image->disk);
        Storage::disk('local')->assertExists($image->image_url);

        Livewire::actingAs($owner)
            ->test(ProjectsShow::class, ['project' => $project->fresh()])
            ->assertSet('activeImageIndex', 0);

        $this->actingAs($owner)
            ->get(route('projects.image', ['project' => $project, 'projectImage' => $image]))
            ->assertOk();
    }

    public function test_member_created_project_assigns_self_as_leader(): void
    {
        $member = User::factory()->create();
        $otherLeader = User::factory()->create(['name' => 'Other Leader']);

        Livewire::actingAs($member)
            ->test(ProjectsIndex::class)
            ->set('name', 'Member project')
            ->set('description', 'Created by a member')
            ->set('project_status', 'draft')
            ->set('leader_id', $otherLeader->id)
            ->call('createProject')
            ->assertHasNoErrors();

        $project = Project::query()->where('name', 'Member project')->first();

        $this->assertNotNull($project);
        $this->assertSame($member->id, $project->leader_id);
        $this->assertSame($member->id, $project->created_by);
    }

    public function test_admin_can_assign_another_user_as_project_leader(): void
    {
        $admin = User::factory()->admin()->create();
        $leader = User::factory()->create(['name' => 'Assigned Leader']);

        Livewire::actingAs($admin)
            ->test(ProjectsIndex::class)
            ->set('name', 'Admin project')
            ->set('description', 'Created by an admin')
            ->set('project_status', 'draft')
            ->set('leader_id', $leader->id)
            ->call('createProject')
            ->assertHasNoErrors();

        $project = Project::query()->where('name', 'Admin project')->first();

        $this->assertNotNull($project);
        $this->assertSame($leader->id, $project->leader_id);
    }

    public function test_admin_can_delete_project_with_related_records(): void
    {
        Storage::fake('local');

        $admin = User::factory()->admin()->create();
        $owner = User::factory()->create();
        $project = $this->createProjectFor($owner);
        $this->createImageFixture($project);

        ProjectVolunteer::create([
            'project_id' => $project->id,
            'user_id' => $owner->id,
        ]);

        ProjectComment::create([
            'project_id' => $project->id,
            'user_id' => $owner->id,
            'comment' => 'Keep me from blocking delete',
        ]);

        DB::table('project_tasks')->insert([
            'project_id' => $project->id,
            'user_id' => $owner->id,
            'task' => 'A task',
            'task_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Livewire::actingAs($admin)
            ->test(ProjectsShow::class, ['project' => $project])
            ->call('deleteProject')
            ->assertRedirect(route('projects.index'));

        $this->assertDatabaseMissing('projects', ['id' => $project->id]);
        $this->assertDatabaseCount('project_images', 0);
        $this->assertDatabaseCount('project_volunteers', 0);
        $this->assertDatabaseCount('project_comments', 0);
        $this->assertDatabaseCount('project_tasks', 0);
    }

    public function test_admin_can_delete_project_after_owner_was_erased(): void
    {
        Storage::fake('local');

        $admin = User::factory()->admin()->create();
        $owner = User::factory()->create();
        $project = $this->createProjectFor($owner);
        $this->createImageFixture($project);

        app(UserDataErasureService::class)->erase($owner);

        $project = $project->fresh();
        $this->assertNotNull($project);

        Livewire::actingAs($admin)
            ->test(ProjectsShow::class, ['project' => $project])
            ->assertOk()
            ->call('deleteProject')
            ->assertRedirect(route('projects.index'));

        $this->assertDatabaseMissing('projects', ['id' => $project->id]);
    }
}
