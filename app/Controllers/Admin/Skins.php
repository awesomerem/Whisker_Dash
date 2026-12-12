<?php

namespace App\Controllers\Admin;

use App\Libraries\Audit;
use App\Libraries\SkinService;
use CodeIgniter\HTTP\RedirectResponse;

class Skins extends AdminController
{
    public const ACCESSORIES = ['none', 'bow', 'scarf', 'hat', 'shades', 'crown'];

    public function index(): string
    {
        $edit = (int) $this->request->getGet('edit');

        return $this->admin('admin/skins', [
            'title' => 'Skin catalog', 'skins' => (new SkinService())->catalog(false), 'accessories' => self::ACCESSORIES,
            'edit'  => $edit ? (new SkinService())->find($edit) : null,
        ]);
    }

    public function save(): RedirectResponse
    {
        $p    = $this->request->getPost();
        $id   = (int) ($p['id'] ?? 0);
        $name = trim((string) ($p['name'] ?? ''));
        $slug = strtolower(preg_replace('/[^a-z0-9]+/i', '-', trim((string) ($p['slug'] ?? $name))) ?? '');
        $hex  = static fn ($v) => (is_string($v) && preg_match('/^#[0-9a-fA-F]{6}$/', $v)) ? strtolower($v) : null;
        $data = [
            'name' => $name, 'slug' => trim($slug, '-'), 'price_coins' => max(0, min(100000, (int) ($p['price_coins'] ?? 0))),
            'body' => $hex($p['body'] ?? null), 'dark' => $hex($p['dark'] ?? null), 'cream' => $hex($p['cream'] ?? null),
            'accessory' => in_array($p['accessory'] ?? '', self::ACCESSORIES, true) ? $p['accessory'] : 'none', 'is_active' => ! empty($p['is_active']) ? 1 : 0,
            'bulky' => ! empty($p['bulky']) ? 1 : 0, 'is_special' => ! empty($p['is_special']) ? 1 : 0, 'patch' => empty($p['clear_patch']) ? $hex($p['patch'] ?? null) : null,
        ];
        if ($name === '' || mb_strlen($name) > 40 || $data['slug'] === '' || in_array(null, [$data['body'], $data['dark'], $data['cream']], true)) {
            return redirect()->to('/admin/skins' . ($id ? "?edit={$id}" : ''))->with('error', 'Give the skin a name and three valid colours.');
        }

        $db = db_connect();
        if ($id) {
            $cur = $db->table('skins')->where('id', $id)->get()->getRowArray();
            if ($cur === null) {
                return redirect()->to('/admin/skins')->with('error', 'Skin not found.');
            }
            if ((int) $cur['is_default'] === 1) {            // the default skin stays free and always active
                $data['price_coins'] = 0;
                $data['is_active']   = 1;
            }
            $dupe = $db->table('skins')->where('slug', $data['slug'])->where('id !=', $id)->countAllResults();
            if ($dupe) {
                return redirect()->to("/admin/skins?edit={$id}")->with('error', 'Another skin already uses that slug.');
            }
            $db->table('skins')->where('id', $id)->update($data);
            Audit::log((int) $this->me()['id'], 'skin.update', 'skin', $id, $name);
        } else {
            if ($db->table('skins')->where('slug', $data['slug'])->countAllResults()) {
                return redirect()->to('/admin/skins')->with('error', 'A skin with that slug already exists.');
            }
            $db->table('skins')->insert($data + ['is_default' => 0, 'created_at' => wd_dt()]);
            Audit::log((int) $this->me()['id'], 'skin.create', 'skin', (int) $db->insertID(), $name);
        }

        return redirect()->to('/admin/skins')->with('success', 'Skin saved.');
    }
}
