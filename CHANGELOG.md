# Journal des modifications

Toutes les modifications notables de l'extension Social Auth+ sont consignées ici.

Le format suit [Keep a Changelog](https://keepachangelog.com/fr/1.1.0/) et le projet adhère au [versionnage sémantique](https://semver.org/lang/fr/).

## [1.4.2] - 2026-12-25

### Corrigé

- L'URL de redirection d'un réseau social ne peut être que le retour de cette boutique (`/auth/<réseau>/callback`). Une adresse déjà enregistrée qui est ce retour continue de fonctionner, avec ou sans barre oblique finale et en http comme en https ; toute autre adresse est ignorée au profit du retour de la boutique.

## [1.4.1] - 2026-12-24

### Ajouté

- Commande `socialauth:purge-refresh-tokens` : supprime les jetons de rafraîchissement enregistrés par les versions précédentes. `--dry-run` les compte sans rien supprimer, `--force` ne demande pas de confirmation.

### Modifié

- L'inscription par réseau social suit les règles de l'inscription du site : inscription ouverte ou fermée, adresses bannies, conditions générales, captcha, question « Comment nous avez-vous connus ? ». Avec ClientXCMS 2.18, le compte est créé quand le client ouvre le lien envoyé à son adresse, puis il se connecte avec son réseau social.
- L'adresse et l'identifiant du compte viennent toujours du réseau social. Le formulaire ne demande que le profil.
- Un réseau social qui ne transmet aucune adresse mène au formulaire d'inscription. Le client associe ensuite ce réseau depuis son profil.
- Dissocier un réseau social passe par une page de confirmation. Pour dissocier le dernier, le client saisit le mot de passe de son compte, et garde ainsi un moyen de se connecter.
- GitHub : l'extension demande l'accès aux adresses du compte (`user:email`) et retient l'adresse principale vérifiée. GitHub peut redemander son accord au client à la prochaine connexion.
- Les jetons de rafraîchissement des réseaux sociaux ne sont plus conservés : aucune fonction ne les utilisait.

### Après la mise à jour

- Recommandé : supprimez les jetons déjà enregistrés. Comptez-les avec `php artisan socialauth:purge-refresh-tokens --dry-run`, puis supprimez-les avec `php artisan socialauth:purge-refresh-tokens`. La suppression est définitive, les comptes associés le restent.
- Les clients déjà inscrits par un réseau social se connectent comme avant.
- Si votre application GitHub est une « GitHub App », donnez-lui la permission de lecture « Email addresses ».
