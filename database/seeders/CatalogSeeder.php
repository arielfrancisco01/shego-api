<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Catalog\Actions\RecalculateProductSummary;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Media;
use App\Modules\Catalog\Models\Product;
use App\Modules\Stores\Models\CommercialHub;
use App\Modules\Stores\Models\Store;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * Catálogo de demonstração igual ao do frontend (marketplace-data.ts).
 * Idempotente: pode correr várias vezes. Valores em unidades menores (Kz x 100).
 *
 *   php artisan db:seed --class=CatalogSeeder
 */
class CatalogSeeder extends Seeder
{
    public function run(RecalculateProductSummary $recalculate): void
    {
        $categories = [
            'moda' => 'Moda', 'tecnologia' => 'Tecnologia', 'acessorios' => 'Acessórios',
            'casa' => 'Casa', 'desporto' => 'Desporto', 'beleza' => 'Beleza',
        ];

        $position = 0;
        foreach ($categories as $slug => $name) {
            Category::query()->updateOrCreate(['slug' => $slug], [
                'name' => $name, 'position' => $position++, 'is_active' => true,
            ]);
        }

        $hub = CommercialHub::query()->updateOrCreate(['slug' => 'polo-demonstracao'], ['name' => 'Polo de demonstração', 'status' => 'active']);

        $stores = [
            'passo-certo' => 'Passo Certo', 'ponto-digital' => 'Ponto Digital',
            'casa-da-moda' => 'Casa da Moda', 'casa-viva' => 'Casa Viva', 'ritual-natural' => 'Ritual Natural',
        ];

        foreach ($stores as $slug => $name) {
            Store::query()->updateOrCreate(['slug' => $slug], ['name' => $name, 'status' => 'active', 'commercial_hub_id' => $hub->id]);
        }

        // slug, nome, categoria, loja, preço Kz, preço antigo Kz, avaliação, avaliações, vendidos, stock, cor, destaque, imagem, descrição
        $items = [
            ['tenis-runner', 'Ténis Runner Move', 'desporto', 'passo-certo', 28500, 35000, 4.8, 124, 342, 24, 'Branco / Coral', true, 'product-sneaker.jpg', 'Conforto leve para acompanhar o seu ritmo, do treino ao dia a dia.'],
            ['auscultadores-studio', 'Auscultadores Studio sem fios', 'tecnologia', 'ponto-digital', 42500, 52000, 4.9, 86, 216, 12, 'Preto', true, 'product-headphones.jpg', 'Som envolvente e conforto para ouvir música, trabalhar e viajar.'],
            ['mala-aurora', 'Mala tiracolo Aurora', 'acessorios', 'casa-da-moda', 32000, null, 4.7, 58, 158, 8, 'Caramelo', true, 'product-handbag.jpg', 'Uma mala versátil com acabamento cuidado para todos os dias.'],
            ['relogio-pulse', 'Relógio inteligente Pulse', 'tecnologia', 'ponto-digital', 39500, 47000, 4.6, 91, 189, 17, 'Verde-oliva', true, 'product-watch.jpg', 'Um parceiro prático para acompanhar o movimento e as suas rotinas.'],
            ['tenis-city', 'Ténis City Essential', 'moda', 'passo-certo', 24500, null, 4.5, 43, 98, 31, 'Branco', false, 'product-sneaker.jpg', 'Design contemporâneo e conforto para percorrer a cidade.'],
            ['mala-essencial', 'Mala de ombro Essencial', 'moda', 'casa-da-moda', 27800, 33500, 4.6, 36, 74, 5, 'Caramelo', false, 'product-handbag.jpg', 'Uma silhueta intemporal para completar os seus looks favoritos.'],
            ['candeeiro-luz', 'Candeeiro de mesa Luz', 'casa', 'casa-viva', 36700, 42000, 4.8, 29, 62, 7, 'Verde suave', false, 'product-table-lamp.jpg', 'Luz acolhedora e design sereno para transformar o seu espaço.'],
            ['serum-vitamina-c', 'Sérum facial vitamina C', 'beleza', 'ritual-natural', 18500, null, 4.7, 44, 103, 19, '30 ml', false, 'product-serum.jpg', 'Um passo simples para cuidar da pele com leveza na rotina diária.'],
        ];

        $total = count($items);

        foreach ($items as $index => [$slug, $name, $categorySlug, $storeSlug, $price, $oldPrice, $rating, $reviews, $sold, $stock, $color, $featured, $image, $description]) {
            $product = Product::query()->updateOrCreate(['slug' => $slug], [
                'store_id' => Store::query()->where('slug', $storeSlug)->value('id'),
                'category_id' => Category::query()->where('slug', $categorySlug)->value('id'),
                'name' => $name,
                'description' => $description,
                'condition' => 'new',
                'status' => 'active',
                'is_featured' => $featured,
                'currency' => 'AOA',
                'rating_avg' => $rating,
                'rating_count' => $reviews,
                'sold_count' => $sold,
                // O último da lista é o mais recente (igual ao "Mais recentes" do frontend).
                'published_at' => now()->subDays($total - $index),
            ]);

            $product->variants()->updateOrCreate(['sku' => 'SHG-'.strtoupper($slug)], [
                'attributes' => ['color' => $color],
                'price_amount' => $price * 100,
                'compare_at_amount' => $oldPrice !== null ? $oldPrice * 100 : null,
                'currency' => 'AOA',
                'stock_on_hand' => $stock,
                'stock_reserved' => 0,
                'is_active' => true,
                'position' => 0,
            ]);

            $recalculate->handle($product);
            $this->attachImage($product, $image);
        }
    }

    private function attachImage(Product $product, string $file): void
    {
        $source = database_path('seeders/images/'.$file);
        $path = 'products/'.$file;
        $disk = Storage::disk('public');

        if (! $disk->exists($path)) {
            $disk->put($path, (string) file_get_contents($source));
        }

        [$width, $height] = getimagesize($source) ?: [null, null];

        Media::query()->updateOrCreate(
            ['model_type' => $product->getMorphClass(), 'model_id' => $product->id, 'collection' => 'images'],
            [
                'disk' => 'public',
                'path' => $path,
                'mime' => 'image/jpeg',
                'size' => (int) filesize($source),
                'width' => $width,
                'height' => $height,
                'alt' => $product->name,
                'position' => 0,
            ],
        );
    }
}
