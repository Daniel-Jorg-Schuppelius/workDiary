---
title: "Démarrer la saisie des temps"
topic: time-entries.start
version: 4
keywords:
    - chronomètre
    - lancer le chrono
    - arrêter le chrono
    - saisir ses heures
    - enregistrer le temps de travail
    - pointeuse
    - pointer
    - badger
    - nouvelle saisie de temps
    - suivi du temps
    - obligation d'enregistrement
audience: []
schema: process
related:
    - time-entries.edit
    - time-entries.day-close
    - diary-entries.create
    - reports.customer-analysis
---

## Objectif et contexte

La saisie des temps consigne quand et sur quoi on a travaillé — base
des comptes de temps, de la paie et de la facturation aux clients.
L'enregistrement systématique est obligatoire pour les entreprises ;
WorkDiary y répond avec pointeuse, saisies de temps et corrections
traçables.

## Prérequis

- Le **début** (date + heure) — tant que le chronomètre tourne, la fin
  reste ouverte.
- Un **projet** ou **client** pour l'affectation.
- Une **catégorie d'activité**.
- Pour les comptes de temps : un modèle d'horaires enregistré.

## Déroulement recommandé

1. Démarrez via **Nouveau …** → **Saisie de temps** dans la barre latérale
   ou via le **chronomètre** (aussi en tuile du tableau de bord).
2. Affectez le temps en cours à un client, un projet ou une commande —
   l'affectation peut être modifiée ensuite.
3. À l'arrêt, la saisie est créée ; vérifiez-la dans la vue semaine et
   scindez-la au besoin.
4. Les **pauses** se saisissent séparément dans la clôture de journée,
   pas sur l'entrée de temps.

![Vue du jour avec ligne de chronomètre, bilan quotidien et pointeuse](media/zeit/heute-erfassung.png)
*La vue du jour : démarrer le chronomètre, bilan prévu/réel et la pointeuse d’un coup d’œil.*

**Sans connexion :** la barre de saisie d’« Aujourd’hui » enregistre aussi sans réseau les saisies avec durée ou de/à et les transmet au prochain contact — avec les mêmes règles qu’en ligne. Si la journée a été clôturée entre-temps ou si le projet manque, la saisie n’est pas abandonnée en silence mais apparaît comme conflit sous « Modifications hors ligne ». Le minuteur n’est pas disponible hors ligne.

## Exemple pratique

Un technicien lance le chronomètre le matin sur « Maintenance salle
serveurs · Müller GmbH », part chez le client suivant à midi et y
repointe. Le soir, chaque heure est sur la bonne commande — la clôture
de journée n'ajoute que la pause.

## Erreurs fréquentes

- **« Estimer » la fin** au lieu de laisser tourner le chronomètre —
  les corrections coûtent plus cher que l'arrêt.
- **Mettre les pauses dans l'entrée de temps :** elles vont dans la
  clôture de journée, sinon compte de temps et facturation sont faux.
- **Tout saisir sur un client collectif :** sans vraie affectation, le
  temps n'est pas facturable ensuite.

## Effets et prochaines étapes

Chaque saisie alimente comptes de temps, analyses et temps ouverts de
la facturation. Ensuite : vérifier les saisies dans la vue semaine,
tenir la clôture de journée et passer par le circuit de correction
prévu plutôt que de recréer des entrées.
