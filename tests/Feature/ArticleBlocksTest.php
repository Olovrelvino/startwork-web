<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ArticleBlocksTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_publish_headings_and_comparison_table_without_exposing_html(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $body = ['blocks' => [
            ['type' => 'paragraph', 'text' => 'Pembuka artikel.'],
            ['type' => 'heading', 'level' => 2, 'text' => 'Perbandingan pilihan'],
            ['type' => 'table', 'headers' => ['Aspek', 'Pilihan A', 'Pilihan B'],
                'rows' => [['Biaya', '<script>alert(1)</script>', 'Terjangkau']]],
        ]];
        $article = $this->actingAs($admin)->postJson('/api/admin/articles', [
            'title' => 'Panduan kerja', 'status' => 'published', 'body_json' => json_encode($body),
        ])->assertCreated()->json('data');

        $this->assertSame('Pembuka artikel.'."\n".'Perbandingan pilihan'."\n".'Aspek Pilihan A Pilihan B'."\n".'Biaya <script>alert(1)</script> Terjangkau', $article['content']);
        $this->get('/articles/'.$article['slug'])->assertOk()
            ->assertSee('<h2>Perbandingan pilihan</h2>', false)
            ->assertSee('<th scope="col">Aspek</th>', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false);
        $this->get('/admin/articles/'.$article['id'].'/edit')->assertOk()
            ->assertSee('Tabel Perbandingan')->assertSee('body_json')
            ->assertSee('article-editor-toolbar', false);
    }

    public function test_bullet_and_numbered_lines_inside_a_paragraph_render_as_indented_html_lists(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $body = ['blocks' => [
            ['type' => 'paragraph', 'text' => "Pembuka.\n- Poin satu\n- <script>alert(1)</script>\n1. Langkah satu\n2. Langkah dua\nPenutup."],
        ]];
        $article = $this->actingAs($admin)->postJson('/api/admin/articles', [
            'title' => 'Panduan dengan daftar', 'status' => 'published', 'body_json' => json_encode($body),
        ])->assertCreated()->json('data');

        $this->get('/articles/'.$article['slug'])->assertOk()
            ->assertSeeInOrder([
                '<p>Pembuka.</p>',
                '<ul><li>Poin satu</li><li>&lt;script&gt;alert(1)&lt;/script&gt;</li></ul>',
                '<ol><li>Langkah satu</li><li>Langkah dua</li></ol>',
                '<p>Penutup.</p>',
            ], false)
            ->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_a_paragraph_without_list_markers_still_renders_as_a_single_paragraph(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $body = ['blocks' => [['type' => 'paragraph', 'text' => "Baris pertama.\nBaris kedua **tebal**."]]];
        $article = $this->actingAs($admin)->postJson('/api/admin/articles', [
            'title' => 'Paragraf biasa', 'status' => 'published', 'body_json' => json_encode($body),
        ])->assertCreated()->json('data');

        $this->get('/articles/'.$article['slug'])->assertOk()
            ->assertSee('<p>Baris pertama.<br', false)
            ->assertSee('Baris kedua <strong>tebal</strong>.</p>', false)
            ->assertDontSee('<ul>', false)
            ->assertDontSee('<ol>', false);
    }

    public function test_author_defaults_to_startwork_and_can_be_set_and_removed_from_the_picklist(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $defaultId = $this->actingAs($admin)->postJson('/api/admin/articles', [
            'title' => 'Artikel tanpa penulis', 'content' => 'Isi.', 'status' => 'published',
        ])->assertCreated()->assertJsonPath('data.author_name', 'StartWork')->json('data.id');
        $this->get('/articles/'.DB::table('articles')->where('id', $defaultId)->value('slug'))
            ->assertOk()->assertSee('Written by StartWork');

        $customId = $this->actingAs($admin)->postJson('/api/admin/articles', [
            'title' => 'Artikel dengan penulis', 'content' => 'Isi.', 'status' => 'published', 'author_name' => '  Redaksi Karier  ',
        ])->assertCreated()->assertJsonPath('data.author_name', 'Redaksi Karier')->json('data.id');
        $this->get('/articles/'.DB::table('articles')->where('id', $customId)->value('slug'))
            ->assertOk()->assertSee('Written by Redaksi Karier');

        $authorId = DB::table('authors')->where('name', 'Redaksi Karier')->value('id');
        $this->assertNotNull($authorId);
        $this->actingAs($admin)->deleteJson('/api/admin/authors/'.$authorId)->assertNoContent();
        $this->assertDatabaseMissing('authors', ['id' => $authorId]);
        // Deleting the picklist entry does not change articles that already used it.
        $this->assertSame('Redaksi Karier', DB::table('articles')->where('id', $customId)->value('author_name'));
    }

    public function test_deleting_an_author_requires_admin_authentication(): void
    {
        $authorId = DB::table('authors')->where('name', 'StartWork')->value('id');
        $this->deleteJson('/api/admin/authors/'.$authorId)->assertUnauthorized();
        $this->assertDatabaseHas('authors', ['id' => $authorId]);
    }

    public function test_an_author_can_be_registered_to_the_picklist_without_saving_an_article(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->postJson('/api/admin/authors', ['name' => 'Tim Konten'])->assertUnauthorized();

        $this->actingAs($admin)->postJson('/api/admin/authors', ['name' => '  Tim Konten  '])
            ->assertCreated()->assertJsonPath('data.name', 'Tim Konten');
        $this->assertDatabaseHas('authors', ['name' => 'Tim Konten']);

        // Registering the same name again does not create a duplicate row.
        $this->actingAs($admin)->postJson('/api/admin/authors', ['name' => 'Tim Konten'])->assertCreated();
        $this->assertSame(1, DB::table('authors')->where('name', 'Tim Konten')->count());
    }

    public function test_tags_are_trimmed_deduplicated_and_capped_at_fifteen(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $tags = array_merge(['  Karier  ', 'karier', 'Lowongan', ''], array_map(fn ($n) => "tag{$n}", range(1, 20)));
        $article = $this->actingAs($admin)->postJson('/api/admin/articles', [
            'title' => 'Artikel dengan tag', 'content' => 'Isi.', 'status' => 'draft', 'tags' => $tags,
        ])->assertCreated()->json('data');

        $stored = json_decode(DB::table('articles')->where('id', $article['id'])->value('tags'), true);
        $this->assertSame(['Karier', 'karier', 'Lowongan', 'tag1', 'tag2', 'tag3', 'tag4', 'tag5', 'tag6',
            'tag7', 'tag8', 'tag9', 'tag10', 'tag11', 'tag12'], $stored);
        $this->assertCount(15, $stored);

        $this->actingAs($admin)->putJson('/api/admin/articles/'.$article['id'], ['tags' => []])
            ->assertOk()->assertJsonPath('data.tags', null);
    }

    public function test_only_an_authenticated_admin_can_preview_a_draft_articles_cover_image(): void
    {
        $this->getJson('/api/admin/articles/'.Str::uuid().'/cover')->assertUnauthorized();

        $admin = User::factory()->create(['role' => 'admin']);
        $article = $this->actingAs($admin)->postJson('/api/admin/articles', [
            'title' => 'Draft dengan sampul', 'content' => 'Isi.', 'status' => 'draft',
            'cover_file' => UploadedFile::fake()->image('cover.jpg', 800, 600),
        ])->assertCreated()->json('data');

        $this->get('/api/admin/articles/'.$article['id'].'/cover')->assertOk();
        // The public cover route only serves published articles, so a draft's cover stays hidden from it.
        $this->get('/articles/'.$article['slug'].'/cover')->assertNotFound();
    }

    public function test_inline_text_formatting_renders_bold_italic_underline_and_link_while_escaping_html(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $body = ['blocks' => [
            ['type' => 'paragraph', 'text' => '**Tebal**, *miring*, __garis bawah__, dan [tautan](https://example.com) <script>alert(1)</script>'],
        ]];
        $article = $this->actingAs($admin)->postJson('/api/admin/articles', [
            'title' => 'Format teks', 'status' => 'published', 'body_json' => json_encode($body),
        ])->assertCreated()->json('data');

        $this->get('/articles/'.$article['slug'])->assertOk()
            ->assertSee('<strong>Tebal</strong>', false)
            ->assertSee('<em>miring</em>', false)
            ->assertSee('<u>garis bawah</u>', false)
            ->assertSee('href="https://example.com"', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_inline_images_can_be_staged_before_the_article_exists_and_are_converted_under_100kb(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin']);
        $stagingId = (string) Str::uuid();

        // The "Gambar" block button is usable from the very first blank article, before any save.
        $uploaded = $this->actingAs($admin)->post('/api/admin/articles/'.$stagingId.'/images', [
            'image' => UploadedFile::fake()->image('draft-cover.png', 1600, 900),
        ], ['Accept' => 'application/json'])->assertCreated()->json();
        $file = $uploaded['file'];
        $path = "article-media/{$stagingId}/{$file}";
        Storage::disk('local')->assertExists($path);
        $this->assertLessThanOrEqual(100 * 1024, Storage::disk('local')->size($path));

        $body = ['blocks' => [['type' => 'image', 'file' => $file, 'alt' => 'Pratinjau draf', 'caption' => 'Sampul draf']]];
        $article = $this->postJson('/api/admin/articles', [
            'id' => $stagingId, 'title' => 'Artikel dari draf gambar', 'status' => 'published', 'body_json' => json_encode($body),
        ])->assertCreated()->json('data');

        $this->assertSame($stagingId, $article['id']);
        $this->get('/articles/'.$article['slug'])->assertOk()->assertSee('alt="Pratinjau draf"', false);
    }

    public function test_image_block_without_alt_text_falls_back_to_caption_or_a_default(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin']);
        $id = (string) Str::uuid();
        $uploaded = $this->actingAs($admin)->post('/api/admin/articles/'.$id.'/images', [
            'image' => UploadedFile::fake()->image('a.png', 800, 600),
        ], ['Accept' => 'application/json'])->assertCreated()->json();
        $file = $uploaded['file'];

        $withCaption = ['blocks' => [['type' => 'image', 'file' => $file, 'caption' => 'Tim kantor']]];
        $article = $this->postJson('/api/admin/articles', [
            'id' => $id, 'title' => 'Tanpa alt dengan caption', 'status' => 'published', 'body_json' => json_encode($withCaption),
        ])->assertCreated()->json('data');
        $this->get('/articles/'.$article['slug'])->assertOk()->assertSee('alt="Tim kantor"', false);

        $id2 = (string) Str::uuid();
        $uploaded2 = $this->actingAs($admin)->post('/api/admin/articles/'.$id2.'/images', [
            'image' => UploadedFile::fake()->image('b.png', 800, 600),
        ], ['Accept' => 'application/json'])->assertCreated()->json();
        $withoutCaption = ['blocks' => [
            ['type' => 'paragraph', 'text' => 'Isi.'],
            ['type' => 'image', 'file' => $uploaded2['file'], 'caption' => ''],
        ]];
        $article2 = $this->postJson('/api/admin/articles', [
            'id' => $id2, 'title' => 'Tanpa alt tanpa caption', 'status' => 'published', 'body_json' => json_encode($withoutCaption),
        ])->assertCreated()->json('data');
        $this->get('/articles/'.$article2['slug'])->assertOk()->assertSee('alt="Gambar artikel"', false);
    }

    public function test_inline_image_upload_rejects_files_over_8mb(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin']);
        $id = $this->actingAs($admin)->postJson('/api/admin/articles', [
            'title' => 'Artikel', 'content' => 'Isi', 'status' => 'draft',
        ])->assertCreated()->json('data.id');

        $this->post('/api/admin/articles/'.$id.'/images', [
            'image' => UploadedFile::fake()->image('too-big.jpg')->size(8193),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('image');
    }

    public function test_inline_image_is_private_until_published_and_removed_file_is_cleaned(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin']);
        $article = $this->actingAs($admin)->postJson('/api/admin/articles', [
            'title' => 'Artikel bergambar', 'status' => 'draft',
            'body_json' => json_encode(['blocks' => [['type' => 'paragraph', 'text' => 'Awal.']]]),
        ])->assertCreated()->json('data');
        $id = $article['id'];
        $slug = $article['slug'];

        $uploaded = $this->post('/api/admin/articles/'.$id.'/images', [
            'image' => UploadedFile::fake()->image('inside.png'),
        ], ['Accept' => 'application/json'])->assertCreated()->json();
        $file = $uploaded['file'];
        $path = "article-media/{$id}/{$file}";
        Storage::disk('local')->assertExists($path);
        $this->get('/api/admin/articles/'.$id.'/images/'.$file)->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->get('/articles/'.$slug.'/images/'.$file)->assertNotFound();

        $body = ['blocks' => [
            ['type' => 'paragraph', 'text' => 'Awal.'],
            ['type' => 'image', 'file' => $file, 'alt' => 'Tim bekerja', 'caption' => 'Di kantor'],
            ['type' => 'heading', 'level' => 3, 'text' => 'Bagian akhir'],
        ]];
        $this->putJson('/api/admin/articles/'.$id, [
            'status' => 'published', 'body_json' => json_encode($body),
        ])->assertOk();
        $this->get('/articles/'.$slug)->assertOk()->assertSee('alt="Tim bekerja"', false)
            ->assertSee('Di kantor');
        $this->get('/articles/'.$slug.'/images/'.$file)->assertOk()->assertHeader('Content-Type', 'image/webp');

        $this->putJson('/api/admin/articles/'.$id, ['status' => 'draft'])->assertOk();
        $this->get('/articles/'.$slug)->assertNotFound();
        $this->get('/articles/'.$slug.'/images/'.$file)->assertNotFound();
        $this->putJson('/api/admin/articles/'.$id, ['status' => 'published'])->assertOk();

        $this->putJson('/api/admin/articles/'.$id, [
            'body_json' => json_encode(['blocks' => [['type' => 'paragraph', 'text' => 'Tanpa gambar.']]]),
        ])->assertOk();
        Storage::disk('local')->assertMissing($path);
        $this->get('/articles/'.$slug.'/images/'.$file)->assertNotFound();
    }

    public function test_invalid_or_foreign_media_is_rejected_and_roles_remain_protected(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin']);
        $article = $this->actingAs($admin)->postJson('/api/admin/articles', [
            'title' => 'Artikel aman', 'content' => 'Teks lama', 'status' => 'draft',
        ])->assertCreated()->json('data');
        $id = $article['id'];

        $this->putJson('/api/admin/articles/'.$id, [
            'body_json' => json_encode(['blocks' => [['type' => 'image', 'file' => '../secret.webp', 'alt' => 'Rahasia']]]),
        ])->assertUnprocessable()->assertJsonValidationErrors('body_json');
        $this->putJson('/api/admin/articles/'.$id, [
            'body_json' => json_encode(['blocks' => [['type' => 'html', 'html' => '<script>alert(1)</script>']]]),
        ])->assertUnprocessable()->assertJsonValidationErrors('body_json');
        $this->putJson('/api/admin/articles/'.$id, [
            'status' => 'published', 'body_json' => json_encode(['blocks' => []]),
        ])->assertUnprocessable()->assertJsonValidationErrors('content');
        $this->post('/api/admin/articles/'.$id.'/images', [
            'image' => UploadedFile::fake()->create('note.txt', 1, 'text/plain'),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('image');

        foreach (['employer', 'jobseeker'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))
                ->postJson('/api/admin/articles/'.$id.'/images')->assertForbidden();
            $this->get('/api/admin/articles/'.$id.'/images/00000000-0000-0000-0000-000000000000.webp')->assertForbidden();
        }
        $this->assertDatabaseHas('articles', ['id' => $id, 'status' => 'draft', 'content' => 'Teks lama']);
    }

    public function test_legacy_text_update_replaces_structured_body_and_delete_cleans_media_directory(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin']);
        $article = $this->actingAs($admin)->postJson('/api/admin/articles', [
            'title' => 'Artikel lama', 'content' => 'Teks lama', 'status' => 'draft',
        ])->assertCreated()->json('data');
        $id = $article['id'];
        $this->get('/admin/articles/'.$id.'/edit')->assertOk()->assertSee('Teks lama');
        $this->postJson('/api/admin/articles/'.$id.'/images', [])->assertUnprocessable();
        $file = $this->post('/api/admin/articles/'.$id.'/images', [
            'image' => UploadedFile::fake()->image('inside.jpg'),
        ], ['Accept' => 'application/json'])->assertCreated()->json('file');
        $path = "article-media/{$id}/{$file}";
        $this->putJson('/api/admin/articles/'.$id, [
            'body_json' => json_encode(['blocks' => [
                ['type' => 'paragraph', 'text' => 'Isi baru'],
                ['type' => 'image', 'file' => $file, 'alt' => 'Foto'],
            ]]),
        ])->assertOk();
        $this->putJson('/api/admin/articles/'.$id, ['content' => 'Kembali ke teks biasa'])->assertOk();
        $this->assertNull(DB::table('articles')->where('id', $id)->value('body_json'));
        Storage::disk('local')->assertMissing($path);

        $secondFile = $this->post('/api/admin/articles/'.$id.'/images', [
            'image' => UploadedFile::fake()->image('leftover.png'),
        ], ['Accept' => 'application/json'])->assertCreated()->json('file');
        Storage::disk('local')->assertExists("article-media/{$id}/{$secondFile}");
        $this->deleteJson('/api/admin/articles/'.$id)->assertNoContent();
        Storage::disk('local')->assertMissing("article-media/{$id}/{$secondFile}");
    }
}
