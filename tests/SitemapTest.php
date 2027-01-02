<?php

use Illuminate\Support\Facades\Storage;
use Spatie\Sitemap\Contracts\Sitemapable;
use Spatie\Sitemap\Sitemap;
use Spatie\Sitemap\Tags\Url;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

use function Spatie\Snapshots\assertMatchesXmlSnapshot;

beforeEach(function () {
    $this->sitemap = new Sitemap;
});

it('provides a create method', function () {
    $sitemap = Sitemap::create();

    expect($sitemap)->toBeInstanceOf(Sitemap::class);
});

it('can render an empty sitemap', function () {
    assertMatchesXmlSnapshot($this->sitemap->render());
});

it('leaves out control characters that xml does not allow', function () {
    $controlCharacters = "\x00\x01\x02\x03\x04\x05\x06\x07\x08\x0B\x0C\x0E\x0F"
        ."\x10\x11\x12\x13\x14\x15\x16\x17\x18\x19\x1A\x1B\x1C\x1D\x1E\x1F";
    $text = "Café\t東京\n😀\r& < > \" '";
    $dirtyText = "{$controlCharacters}{$text}{$controlCharacters}";

    $this->sitemap->add(
        Url::create('https://example.com/page')
            ->addImage('https://example.com/image.jpg', $dirtyText)
            ->addVideo('https://example.com/thumbnail.jpg', $dirtyText, $dirtyText, 'https://example.com/video.mp4')
            ->addNews('Publication', 'en', $dirtyText, $this->now)
    );

    $xml = $this->sitemap->render();
    $sitemap = new DOMDocument;
    $normalizedText = str_replace("\r", "\n", $text);

    expect($xml)->toContain(htmlspecialchars($text, ENT_QUOTES, 'UTF-8'))
        ->and($sitemap->loadXML($xml))->toBeTrue()
        ->and($sitemap->getElementsByTagName('caption')->item(0)->textContent)->toBe($normalizedText)
        ->and($sitemap->getElementsByTagName('description')->item(0)->textContent)->toBe($normalizedText)
        ->and($sitemap->getElementsByTagNameNS('http://www.google.com/schemas/sitemap-video/1.1', 'title')->item(0)->textContent)->toBe($normalizedText)
        ->and($sitemap->getElementsByTagNameNS('http://www.google.com/schemas/sitemap-news/0.9', 'title')->item(0)->textContent)->toBe($normalizedText);
});

it('can write a sitemap to a file', function () {
    $path = temporaryDirectory()->path('test.xml');

    $this->sitemap->writeToFile($path);

    assertMatchesXmlSnapshot(file_get_contents($path));
});

it('can write a sitemap to a storage disk', function () {
    Storage::fake('sitemap');
    $this->sitemap->writeToDisk('sitemap', 'sitemap.xml');
    $visibility = Storage::disk('sitemap')->getVisibility('sitemap.xml');

    assertMatchesXmlSnapshot(Storage::disk('sitemap')->get('sitemap.xml'));
    expect($visibility)->toBe('private');
});

it('can write a sitemap to a storage disk with public visibility', function () {
    Storage::fake('sitemap');
    $this->sitemap->writeToDisk('sitemap', 'sitemap.xml', true);
    $visibility = Storage::disk('sitemap')->getVisibility('sitemap.xml');

    assertMatchesXmlSnapshot(Storage::disk('sitemap')->get('sitemap.xml'));
    expect($visibility)->toBe('public');
});

test('an url string can be added to the sitemap', function () {
    $this->sitemap->add('/home');

    assertMatchesXmlSnapshot($this->sitemap->render());
});

test('an empty string cannot be added to the sitemap', function () {
    $this->sitemap->add('');
    $this->sitemap->add('  ');

    assertMatchesXmlSnapshot($this->sitemap->render());
});

test('an url cannot be added twice to the sitemap', function () {
    $this->sitemap->add('/home');
    $this->sitemap->add('/home');

    assertMatchesXmlSnapshot($this->sitemap->render());
});

test('an url with an alternate can be added to the sitemap', function () {
    $url = Url::create('/home')
        ->addAlternate('/thuis', 'nl')
        ->addAlternate('/maison', 'fr');

    $this->sitemap->add($url);

    assertMatchesXmlSnapshot($this->sitemap->render());
});

test('an url object can be added to the sitemap', function () {
    $this->sitemap->add(Url::create('/home'));

    assertMatchesXmlSnapshot($this->sitemap->render());
});

test('multiple urls can be added to the sitemap', function () {
    $this->sitemap
        ->add(Url::create('/home'))
        ->add(Url::create('/contact'));

    assertMatchesXmlSnapshot($this->sitemap->render());
});

it('can render an url with all its set properties', function () {
    $this->sitemap
        ->add(
            Url::create('/home')
                ->setLastModificationDate($this->now->subDay())
                ->setChangeFrequency(Url::CHANGE_FREQUENCY_YEARLY)
                ->setPriority(0.1)
        );

    assertMatchesXmlSnapshot($this->sitemap->render());
});

it('can render an url with priority 0', function () {
    $this->sitemap
        ->add(
            Url::create('/home')
                ->setLastModificationDate($this->now->subDay())
                ->setChangeFrequency(Url::CHANGE_FREQUENCY_YEARLY)
                ->setPriority(0.0)
        );

    assertMatchesXmlSnapshot($this->sitemap->render());
});

it('can determine if it contains a given url', function () {
    $this->sitemap
        ->add('/page1')
        ->add('/page2')
        ->add('/page3');

    expect($this->sitemap->hasUrl('/page2'))->toBeTrue();
});

it('can get a specific url', function () {
    $this->sitemap->add('/page1');
    $this->sitemap->add('/page2');

    $url = $this->sitemap->getUrl('/page2');

    expect($url)->toBeInstanceOf(Url::class)
        ->url->toBe('/page2');
});

it('returns null when getting a non-existing url', function () {
    expect($this->sitemap->getUrl('/page1'))->toBeNull();

    $this->sitemap->add('/page1');

    expect($this->sitemap->getUrl('/page1'))->not->toBeNull()
        ->and($this->sitemap->getUrl('/page2'))->toBeNull();
});

test('a url object cannot be added twice to the sitemap', function () {
    $this->sitemap->add(Url::create('/home'));
    $this->sitemap->add(Url::create('/home'));

    assertMatchesXmlSnapshot($this->sitemap->render());
});

it('renders the first tag when an url is added more than once', function () {
    $this->sitemap
        ->add(Url::create('/home')->setPriority(0.1))
        ->add('/contact')
        ->add(Url::create('/home')->setPriority(0.9));

    expect($this->sitemap->getTags())->toHaveCount(3)
        ->and($this->sitemap->render())
        ->toContain('<priority>0.1</priority>')
        ->not->toContain('<priority>0.9</priority>');
});

it('renders every url once when a tag is changed after it was added', function () {
    $tag = Url::create('/old');

    $this->sitemap->add($tag);

    $tag->setUrl('/new');

    $rendered = $this->sitemap
        ->add('/old')
        ->add('/new')
        ->render();

    expect(substr_count($rendered, '/old</loc>'))->toBe(1)
        ->and(substr_count($rendered, '/new</loc>'))->toBe(1);
});

test('an instance can return a response', function () {
    $this->sitemap->add(Url::create('/home'));

    expect($this->sitemap->toResponse(new Request))
        ->toBeInstanceOf(Response::class);
});

test('multiple urls can be added in one call', function () {
    $this->sitemap->add([
        Url::create('/'),
        '/home',
        Url::create('/home'), // filtered
    ]);

    assertMatchesXmlSnapshot($this->sitemap->render());
});

test('sitemapable object with empty string cannot be added', function () {
    $this->sitemap
        ->add(new class implements Sitemapable
        {
            public function toSitemapTag(): Url|string|array
            {
                return '';
            }
        })
        ->add(new class implements Sitemapable
        {
            public function toSitemapTag(): Url|string|array
            {
                return '  ';
            }
        });

    assertMatchesXmlSnapshot($this->sitemap->render());
});

test('sitemapable object can be added', function () {
    $this->sitemap
        ->add(new class implements Sitemapable
        {
            public function toSitemapTag(): Url|string|array
            {
                return '/';
            }
        })
        ->add(new class implements Sitemapable
        {
            public function toSitemapTag(): Url|string|array
            {
                return Url::create('/home');
            }
        })
        ->add(new class implements Sitemapable
        {
            public function toSitemapTag(): Url|string|array
            {
                return [
                    'blog/post-1',
                    Url::create('/blog/post-2'),
                ];
            }
        });

    assertMatchesXmlSnapshot($this->sitemap->render());
});

test('sitemapable objects can be added', function () {
    $this->sitemap->add(collect([
        new class implements Sitemapable
        {
            public function toSitemapTag(): Url|string|array
            {
                return 'blog/post-1';
            }
        },
        new class implements Sitemapable
        {
            public function toSitemapTag(): Url|string|array
            {
                return 'blog/post-2';
            }
        },
        new class implements Sitemapable
        {
            public function toSitemapTag(): Url|string|array
            {
                return 'blog/post-3';
            }
        },
    ]));

    assertMatchesXmlSnapshot($this->sitemap->render());
});

it('can render a sitemap with a stylesheet', function () {
    $this->sitemap
        ->setStylesheet('/sitemap.xsl')
        ->add('/home');

    $rendered = $this->sitemap->render();

    expect($rendered)->toContain('<?xml-stylesheet type="text/xsl" href="/sitemap.xsl"?>');
    assertMatchesXmlSnapshot($rendered);
});

it('does not render a stylesheet when not set', function () {
    $this->sitemap->add('/home');

    expect($this->sitemap->render())->not->toContain('xml-stylesheet');
});

it('can split a sitemap into multiple files with an index', function () {
    $path = temporaryDirectory()->path('sitemap.xml');

    $this->sitemap
        ->maxTagsPerSitemap(2)
        ->add('/page1')
        ->add('/page2')
        ->add('/page3')
        ->add('/page4')
        ->add('/page5')
        ->writeToFile($path);

    $indexContent = file_get_contents($path);

    expect($indexContent)->toContain('<sitemapindex');

    $dir = dirname($path);

    expect(file_exists("{$dir}/sitemap_0.xml"))->toBeTrue()
        ->and(file_exists("{$dir}/sitemap_1.xml"))->toBeTrue()
        ->and(file_exists("{$dir}/sitemap_2.xml"))->toBeTrue();

    $chunk0 = file_get_contents("{$dir}/sitemap_0.xml");
    $chunk1 = file_get_contents("{$dir}/sitemap_1.xml");
    $chunk2 = file_get_contents("{$dir}/sitemap_2.xml");

    expect($chunk0)->toContain('/page1')->toContain('/page2')
        ->and($chunk1)->toContain('/page3')->toContain('/page4')
        ->and($chunk2)->toContain('/page5');
});

it('leaves out duplicate urls when splitting', function () {
    $path = temporaryDirectory()->path('sitemap.xml');

    $this->sitemap
        ->maxTagsPerSitemap(2)
        ->add('/page1')
        ->add(Url::create('/page1')->setPriority(0.9))
        ->add('/page2')
        ->add('/page3')
        ->writeToFile($path);

    $dir = dirname($path);

    expect(file_get_contents("{$dir}/sitemap_0.xml"))
        ->toContain('/page1')
        ->toContain('/page2')
        ->not->toContain('<priority>0.9</priority>')
        ->and(file_get_contents("{$dir}/sitemap_1.xml"))->toContain('/page3')
        ->and(file_exists("{$dir}/sitemap_2.xml"))->toBeFalse();
});

it('links split files by their public path or falls back to their filename', function (string $directory, string $publicDirectory, string $urlDirectory) {
    $basePath = temporaryDirectory()->path();
    $outputDirectory = "{$basePath}/{$directory}";
    mkdir($outputDirectory, 0777, true);
    app()->usePublicPath("{$basePath}/{$publicDirectory}");
    app('url')->forceRootUrl('https://example.com/base');
    app('url')->forceScheme('https');
    $path = str_replace('/', DIRECTORY_SEPARATOR, "{$outputDirectory}/sitemap.xml");

    $this->sitemap
        ->maxTagsPerSitemap(2)
        ->add('/page1')
        ->add('/page2')
        ->add('/page3')
        ->writeToFile($path);

    $index = simplexml_load_string(file_get_contents($path));

    expect(file_exists("{$outputDirectory}/sitemap_0.xml"))->toBeTrue()
        ->and(file_exists("{$outputDirectory}/sitemap_1.xml"))->toBeTrue()
        ->and((string) $index->sitemap[0]->loc)->toBe("https://example.com/base/{$urlDirectory}sitemap_0.xml")
        ->and((string) $index->sitemap[1]->loc)->toBe("https://example.com/base/{$urlDirectory}sitemap_1.xml");
})->with([
    'public root' => ['public', 'public', ''],
    'nested public directory' => ['public/sitemaps/nested', 'public', 'sitemaps/nested/'],
    'outside public directory' => ['private/sitemaps', 'public', ''],
    'public path prefix in sibling directory' => ['public-other/sitemaps', 'public', ''],
    'trailing separator on public path' => ['public/sitemaps', 'public/', 'sitemaps/'],
    'Windows trailing separator on public path' => ['public/sitemaps', 'public\\', 'sitemaps/'],
    'Windows separators on public path' => ['public/nested/sitemaps', 'public\\nested', 'sitemaps/'],
]);

it('does not split when tag count is within the limit', function () {
    $path = temporaryDirectory()->path('sitemap.xml');

    $this->sitemap
        ->maxTagsPerSitemap(10)
        ->add('/page1')
        ->add('/page2')
        ->writeToFile($path);

    $content = file_get_contents($path);

    expect($content)->toContain('<urlset')
        ->and($content)->not->toContain('<sitemapindex');
});

it('can split a sitemap when writing to disk', function (string $directory) {
    Storage::fake('sitemap');

    $this->sitemap
        ->maxTagsPerSitemap(2)
        ->add('/page1')
        ->add('/page2')
        ->add('/page3')
        ->writeToDisk('sitemap', "{$directory}sitemap.xml");

    expect(Storage::disk('sitemap')->exists("{$directory}sitemap.xml"))->toBeTrue()
        ->and(Storage::disk('sitemap')->exists("{$directory}sitemap_0.xml"))->toBeTrue()
        ->and(Storage::disk('sitemap')->exists("{$directory}sitemap_1.xml"))->toBeTrue();

    $index = simplexml_load_string(Storage::disk('sitemap')->get("{$directory}sitemap.xml"));

    expect((string) $index->sitemap[0]->loc)->toBe("http://localhost/{$directory}sitemap_0.xml")
        ->and((string) $index->sitemap[1]->loc)->toBe("http://localhost/{$directory}sitemap_1.xml");
})->with(['', 'sitemaps/nested/']);

it('propagates stylesheet to chunk sitemaps and index when splitting', function () {
    $path = temporaryDirectory()->path('sitemap.xml');

    $this->sitemap
        ->setStylesheet('/sitemap.xsl')
        ->maxTagsPerSitemap(2)
        ->add('/page1')
        ->add('/page2')
        ->add('/page3')
        ->writeToFile($path);

    $indexContent = file_get_contents($path);
    $dir = dirname($path);
    $chunk0 = file_get_contents("{$dir}/sitemap_0.xml");
    $chunk1 = file_get_contents("{$dir}/sitemap_1.xml");

    expect($indexContent)->toContain('<?xml-stylesheet type="text/xsl" href="/sitemap.xsl"?>')
        ->and($chunk0)->toContain('<?xml-stylesheet type="text/xsl" href="/sitemap.xsl"?>')
        ->and($chunk1)->toContain('<?xml-stylesheet type="text/xsl" href="/sitemap.xsl"?>');
});

it('can sort urls alphabetically', function () {
    $this->sitemap
        ->add('/zebra')
        ->add('/apple')
        ->add('/monkey')
        ->add('/banana')
        ->sort();

    $tags = $this->sitemap->getTags();

    expect($tags[0]->url)->toBe('/apple')
        ->and($tags[1]->url)->toBe('/banana')
        ->and($tags[2]->url)->toBe('/monkey')
        ->and($tags[3]->url)->toBe('/zebra');
});

it('returns itself when sorting for method chaining', function () {
    $result = $this->sitemap
        ->add('/zebra')
        ->add('/apple')
        ->sort();

    expect($result)->toBe($this->sitemap);
});

it('can sort an empty sitemap without errors', function () {
    $result = $this->sitemap->sort();

    expect($result)->toBe($this->sitemap)
        ->and($this->sitemap->getTags())->toBeEmpty();
});

it('renders sorted urls in correct order', function () {
    $this->sitemap
        ->add('/zoo')
        ->add('/about')
        ->add('/contact')
        ->add('/blog')
        ->sort();

    $rendered = $this->sitemap->render();

    // Check that URLs appear in alphabetical order in the rendered XML
    $aboutPos = strpos($rendered, '/about');
    $blogPos = strpos($rendered, '/blog');
    $contactPos = strpos($rendered, '/contact');
    $zooPos = strpos($rendered, '/zoo');

    expect($aboutPos)->toBeLessThan($blogPos)
        ->and($blogPos)->toBeLessThan($contactPos)
        ->and($contactPos)->toBeLessThan($zooPos);
});

it('can sort url objects with different properties', function () {
    $this->sitemap
        ->add(Url::create('/zoo')->setPriority(1.0))
        ->add(Url::create('/about')->setPriority(0.5))
        ->add(Url::create('/blog')->setChangeFrequency(Url::CHANGE_FREQUENCY_DAILY))
        ->sort();

    $tags = $this->sitemap->getTags();

    expect($tags[0]->url)->toBe('/about')
        ->and($tags[1]->url)->toBe('/blog')
        ->and($tags[2]->url)->toBe('/zoo');
});

it('sorts urls case-sensitively with uppercase first', function () {
    $this->sitemap
        ->add('/Zebra')
        ->add('/apple')
        ->add('/BANANA')
        ->sort();

    $tags = $this->sitemap->getTags();

    // PHP's sort() compares strings case-sensitively, uppercase letters come before lowercase
    expect($tags[0]->url)->toBe('/BANANA')
        ->and($tags[1]->url)->toBe('/Zebra')
        ->and($tags[2]->url)->toBe('/apple');
});
