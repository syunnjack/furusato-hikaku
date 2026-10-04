<?php

namespace App\Http\Controllers;

use App\Models\FurusatoItem;
use App\Models\Municipality;
use Illuminate\Support\Collection;

/**
 * サイトマップ。
 *
 * **1ファイルに27,161URLを平置きしていたので、Search Console で内訳が読めなかった。**
 * 種類ごとに分けると「返礼品は入っているが自治体ページが入っていない」といった
 * 診断ができる（50,000URL/50MB の上限にも余裕を持たせられる）。
 * 送信済みの `/sitemap.xml` はそのまま索引として使えるので、再送信は要らない。
 */
class SitemapController extends Controller
{
    /** 1ファイルあたりの上限。仕様上は50,000だが、読み込みを軽くするため小さく取る。 */
    private const CHUNK = 10000;

    /** 索引。送信済みの URL はここ。 */
    public function index()
    {
        $maps = [
            ['loc' => url('/sitemap-main.xml')],
            ['loc' => url('/sitemap-municipality.xml')],
        ];

        $items = FurusatoItem::count();
        $pages = max(1, (int) ceil(min($items, 40000) / self::CHUNK));
        for ($i = 1; $i <= $pages; $i++) {
            $maps[] = ['loc' => url("/sitemap-item-{$i}.xml")];
        }

        return response()
            ->view('sitemap-index', ['maps' => $maps])
            ->header('Content-Type', 'application/xml');
    }

    /** トップ・固定ページ・都道府県・カテゴリ */
    public function main()
    {
        $urls = collect([
            ['loc' => route('furusato.index'), 'priority' => '1.0'],
            ['loc' => route('about'), 'priority' => '0.3'],
            ['loc' => route('municipalities.index'), 'priority' => '0.8'],
        ])->merge(
            collect(Municipality::PREFECTURE_SLUGS)->map(fn (string $slug) => [
                'loc' => route('municipalities.prefecture', $slug),
                'priority' => '0.7',
            ])->values()
        )->merge(
            // 返礼品が1件も無いカテゴリは、開いても中身が無いので出さない。
            collect(FurusatoItem::CATEGORIES)
                ->filter(fn (string $category) => FurusatoItem::where('category', $category)->exists())
                ->map(fn (string $category) => [
                    'loc' => route('furusato.search', ['category' => $category]),
                    'priority' => '0.8',
                ])
                ->values()
        );

        return $this->xml($urls);
    }

    /** 自治体ページ。総務省の公表値なので内容は年1回しか変わらない。 */
    public function municipality()
    {
        $urls = Municipality::query()
            ->select(['code', 'prefecture', 'city', 'updated_at'])
            ->get()
            ->map(fn (Municipality $municipality) => [
                'loc' => route('municipalities.show', [$municipality->prefecture_slug, $municipality->code]),
                'priority' => '0.6',
                'lastmod' => $municipality->updated_at?->toAtomString(),
            ]);

        return $this->xml($urls);
    }

    /** 返礼品。更新の新しい順に CHUNK 件ずつ。 */
    public function item(int $page)
    {
        $page = max(1, $page);

        $urls = FurusatoItem::query()
            ->select(['id', 'updated_at'])
            ->latest('updated_at')
            ->limit(self::CHUNK)
            ->offset(($page - 1) * self::CHUNK)
            ->get()
            ->map(fn (FurusatoItem $item) => [
                'loc' => route('furusato.show', $item),
                'priority' => '0.6',
                'lastmod' => $item->updated_at?->toAtomString(),
            ]);

        abort_if($urls->isEmpty() && $page > 1, 404);

        return $this->xml($urls);
    }

    private function xml(Collection $urls)
    {
        return response()
            ->view('sitemap', ['urls' => $urls])
            ->header('Content-Type', 'application/xml');
    }
}
