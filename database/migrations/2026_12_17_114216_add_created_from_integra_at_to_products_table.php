<?php

declare(strict_types=1);

use App\Models\IntegraKnownProduct;
use App\Models\Product;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * Az Integra7Syncer az ERP-ben új kódokból rejtett terméket hoz létre; ez a mező
 * jelöli őket, hogy az adminban kiszűrhetők és kézzel bekapcsolhatók legyenek.
 *
 * A már létrehozottakat utólag jelöli: a szinkron ugyanabban a tranzakcióban
 * jegyzi meg a kódot (IntegraKnownProduct), mint ahogy a terméket létrehozza,
 * az első futás (amely csak megjegyez) utáni kódok közül tehát azok a termékek
 * az övéi, amelyek a kóddal egy időben jöttek létre.
 */
return new class() extends Migration
{
    private const int SAME_RUN_SECONDS = 600;

    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->timestamp('created_from_integra_at')->nullable()->after('is_web_visible');
        });

        $firstRun = IntegraKnownProduct::query()->min('created_at');

        if ($firstRun === null) {
            return;
        }

        $laterCodes = IntegraKnownProduct::query()
            ->where('created_at', '>', Carbon::parse($firstRun)->addHour())
            ->pluck('created_at', 'code');

        Product::query()
            ->whereIn('product_code', $laterCodes->keys())
            ->get(['id', 'product_code', 'created_at'])
            ->filter(fn (Product $product): bool => abs($product->created_at->diffInSeconds(Carbon::parse($laterCodes[$product->product_code]))) <= self::SAME_RUN_SECONDS)
            ->each(fn (Product $product): int => Product::query()->whereKey($product->id)->update(['created_from_integra_at' => $product->created_at]));
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn('created_from_integra_at');
        });
    }
};
