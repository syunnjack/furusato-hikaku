<?php

namespace Tests\Feature;

use App\Models\FurusatoItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FurusatoCatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_home_search_filters_and_detail_use_persisted_catalog(): void
    {
        $item = FurusatoItem::create($this->itemAttributes());

        $this->get('/')->assertOk()->assertSee('北海道産 ホタテ 1kg');
        $this->get('/search?sort=popular')->assertOk()->assertSee('北海道産 ホタテ 1kg');
        $this->get('/search?category='.urlencode('海鮮・魚介').'&prefecture='.urlencode('北海道'))
            ->assertOk()
            ->assertSee('北海道産 ホタテ 1kg');
        $this->get('/search?category='.urlencode('肉'))
            ->assertOk()
            ->assertDontSee('北海道産 ホタテ 1kg');
        $this->get(route('furusato.show', $item))
            ->assertOk()
            ->assertSee('楽天市場で最新情報を確認・申し込む');
    }

    public function test_sync_command_imports_real_api_shape(): void
    {
        config()->set('services.rakuten.app_id', 'test-app');
        config()->set('services.rakuten.access_key', 'test-key');
        Http::fake([
            'openapi.rakuten.co.jp/*' => Http::response([
                'Items' => [[
                    'itemCode' => 'shop:api-item',
                    'itemName' => '北海道別海町 ホタテ 1kg',
                    'itemPrice' => 12000,
                    'itemUrl' => 'https://example.com/item',
                    'affiliateUrl' => 'https://example.com/affiliate',
                    'mediumImageUrls' => [['imageUrl' => 'https://example.com/image.jpg']],
                    'shopName' => '北海道別海町ふるさと納税',
                    'shopCode' => 'shop',
                    'catchcopy' => '大粒ほたて',
                    'reviewCount' => 321,
                    'reviewAverage' => 4.8,
                ]],
                'count' => 1,
                'page' => 1,
                'pageCount' => 1,
            ], 200),
        ]);

        $this->artisan('furusato:sync-catalog', ['--pages' => 1, '--delay' => 250])
            ->assertSuccessful();

        $this->assertDatabaseHas('furusato_items', [
            'item_code' => 'shop:api-item',
            'category' => '海鮮・魚介',
            'prefecture' => '北海道',
            'item_price' => 12000,
        ]);
    }

    /** @return array<string, mixed> */
    public function test_構造化データのnameは150字で切られる(): void
    {
        // 楽天の返礼品名は容量の選択肢まで並ぶので150字を超える。
        // Googleのマーチャントリスティングはnameを150字までしか受け付けない。
        $long = '【ふるさと納税】訳あり！おおいた豊後牛 '.str_repeat('500g 1kg 1.5kg 2kg ', 20);
        $item = FurusatoItem::create(['item_name' => $long] + $this->itemAttributes());

        $this->assertGreaterThan(150, mb_strlen($long));
        $this->assertLessThanOrEqual(150, mb_strlen($item->structuredName()));
        $this->assertStringStartsWith('【ふるさと納税】訳あり！おおいた豊後牛', $item->structuredName());
        // 語の途中では切らない。
        $this->assertStringEndsNotWith(' ', $item->structuredName());
        $this->assertStringContainsString($item->structuredName(), $long);

        $json = $this->jsonLd(route('furusato.show', $item), 'Product');
        $this->assertLessThanOrEqual(150, mb_strlen($json['name']));

        $json = $this->jsonLd('/search?keyword='.urlencode('豊後牛'), 'ItemList');
        $this->assertLessThanOrEqual(150, mb_strlen($json['itemListElement'][0]['name']));
    }

    public function test_150字以内のnameはそのまま出る(): void
    {
        $item = FurusatoItem::create($this->itemAttributes());

        $this->assertSame('北海道産 ホタテ 1kg', $item->structuredName());
        $this->assertSame('北海道産 ホタテ 1kg', $this->jsonLd(route('furusato.show', $item), 'Product')['name']);
    }

    /** @return array<string, mixed> */
    private function jsonLd(string $url, string $type): array
    {
        $html = $this->get($url)->assertOk()->getContent();
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', (string) $html, $matches);

        foreach ($matches[1] as $block) {
            $decoded = json_decode(trim($block), true);
            if (is_array($decoded) && ($decoded['@type'] ?? null) === $type) {
                return $decoded;
            }
        }

        $this->fail($type.' のJSON-LDが '.$url.' に無い');
    }

    private function itemAttributes(): array
    {
        return [
            'item_code' => 'shop:hotate',
            'item_name' => '北海道産 ホタテ 1kg',
            'item_price' => 12000,
            'item_url' => 'https://example.com/item',
            'affiliate_url' => 'https://example.com/affiliate',
            'image_url' => 'https://example.com/image.jpg',
            'shop_name' => '北海道紋別市',
            'shop_code' => 'shop',
            'category' => '海鮮・魚介',
            'prefecture' => '北海道',
            'municipality' => '紋別市',
            'catchcopy' => '大粒で食べ応えのあるホタテ',
            'review_count' => 100,
            'review_average' => 4.8,
            'catalog_page' => 1,
            'synced_at' => now(),
        ];
    }
}
