<?php

namespace App\Http\Controllers;

use App\Support\Media;
use Illuminate\Http\Request;

class ProfileAvatarController extends Controller
{
    public function update(Request $request)
    {
        $request->validate([
            'avatar' => 'required|image|mimes:jpg,jpeg,png,webp|max:2048',
        ]);

        $user = $request->user();

        // Supprimer l'ancien avatar s'il existe (on lit le chemin brut,
        // pas l'URL calculée par l'accesseur du modèle).
        $previous = Media::path($user->getRawOriginal('avatar_url'));
        if ($previous && Media::disk()->exists($previous)) {
            Media::disk()->delete($previous);
        }

        // Stocker le nouveau : on garde le chemin relatif en base,
        // l'URL (locale ou signée) est calculée à l'affichage.
        $path = $request->file('avatar')->store('avatars/' . $user->id, Media::diskName());

        $user->update(['avatar_url' => $path]);

        return back()->with('success', 'Photo de profil mise à jour.');
    }
}
