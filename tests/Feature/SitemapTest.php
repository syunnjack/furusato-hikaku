<?php

namespace Tests\Feature;

use App\Models\FurusatoItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * サイトマップを種類ごとに分けたので、索引と各ファイルが成り立つかを確かめる。
 * **送信済みの /sitemap.xml が索引として読めることが前提。** ここが崩れると全部読まれない。
 */
class SitemapTest extends TestCase
{
    use RefreshDatabase;

    public function test_索引が返り_各サイトマップを指す(): void
    {
        $this->makeItem();

        $res = $this->get('/sitemap.xml');

        $res->assertOk();
        $res->assertHeader('Content-Type', 'application/xml');
        $res->assertSee('<sitemapindex', false);
        $res->assertSee('/sitemap-main.xml', false);
        $res->assertSee('/sitemap-municipality.xml', false);
        $res->assertSee('/sitemap-item-1.xml', false);
    }

    public function test_索引が妥当なXMLである(): void
    {
        $this->makeItem();

        $xml = simplexml_load_string($this->get('/sitemap.xml')->getContent());

        $this->assertNotFalse($xml, '索引が XML として読めない');
    }

    public function test_各サイトマップが妥当なXMLで返る(): void
    {
        $this->makeItem();

        foreach (['/sitemap-main.xml', '/sitemap-municipality.xml', '/sitemap-item-1.xml'] as $path) {
            $res = $this->get($path);
            $res->assertOk();
            $res->assertHeader('Content-Type', 'application/xml');
            $this->assertNotFalse(
                simplexml_load_string($res->getContent()),
                "{$path} が XML として読めない"
            );
        }
    }

    public function test_返礼品のサイトマップに商品URLが入る(): void
    {
        $item = $this->makeItem();

        $this->get('/sitemap-item-1.xml')->assertSee(route('furusato.show', $item), false);
    }

    public function test_範囲外のページは404(): void
    {
        $this->get('/sitemap-item-99.xml')->assertNotFound();
    }

    private function makeItem(string $code = 'shop:hotate'): FurusatoItem
    {
        return FurusatoItem::create([
            'item_code' => $code,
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
        ]);
    }
}
