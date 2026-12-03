<?php

declare(strict_types=1);

namespace Prumo\Controllers;

use Prumo\Core\Session;
use Prumo\Services\BrandingService;
use Prumo\Services\UploadException;

final class AdminBrandingController extends Controller
{
    private const ASSETS = ['logo', 'favicon', 'banner'];

    public function show(): void
    {
        $this->requireAdmin();
        $this->view('admin/branding', ['title' => 'Identidade visual']);
    }

    public function update(): void
    {
        $admin = $this->requireAdmin();
        $branding = BrandingService::instance();
        $uid = (int) $admin['id'];

        $errors = $branding->saveTexts(
            $this->request->string('platform_name', 200),
            $this->request->string('platform_subtitle', 400),
            $this->request->string('login_welcome', 1000),
            $uid
        );

        foreach (self::ASSETS as $asset) {
            $file = $this->request->file($asset);
            if ($file === null) {
                continue;
            }
            try {
                $branding->replaceAsset($asset, $file, $uid);
            } catch (UploadException $e) {
                $errors[] = self::label($asset) . ': ' . $e->getMessage();
            }
        }

        if ($errors) {
            foreach ($errors as $error) {
                Session::flash('error', $error);
            }
        } else {
            Session::flash('success', 'Identidade visual atualizada.');
        }
        $this->redirect('/admin/branding');
    }

    public function reset(): void
    {
        $admin = $this->requireAdmin();
        $asset = $this->request->string('asset', 20);
        if (in_array($asset, self::ASSETS, true)) {
            BrandingService::instance()->resetAsset($asset, (int) $admin['id']);
            Session::flash('success', self::label($asset) . ' restaurado para o padrão.');
        }
        $this->redirect('/admin/branding');
    }

    private static function label(string $asset): string
    {
        return ['logo' => 'Logotipo', 'favicon' => 'Favicon', 'banner' => 'Banner da tela de login'][$asset] ?? $asset;
    }
}
