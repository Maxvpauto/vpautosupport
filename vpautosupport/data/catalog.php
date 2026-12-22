<?php
// Export du catalogue VPauto v3. Les identifiants sont résolus dans GLPI.
return json_decode(<<<'JSON'
{
  "routes": {
    "Swift": [
      [
        "",
        "ERP > ERP - Assistance"
      ]
    ],
    "Office 365": [
      [
        "Outlook – messagerie et calendrier",
        "Outlook"
      ],
      [
        "Teams",
        "Teams"
      ],
      [
        "Excel",
        "Excel"
      ],
      [
        "Word",
        "Autre Software"
      ],
      [
        "Compte, licence ou activation",
        "Compte Office/Licences"
      ],
      [
        "Autre outil Office 365",
        "Autre Software"
      ]
    ],
    "VPauto.fr": [
      [
        "",
        "VPAuto.fr"
      ]
    ],
    "Aircall": [
      [
        "",
        "AirCall"
      ]
    ],
    "Application Parc": [
      [
        "",
        "Appli Parc"
      ]
    ],
    "Optim’VO": [
      [
        "",
        "Optim'VO"
      ]
    ],
    "Étincelle": [
      [
        "",
        "Etincelle"
      ]
    ],
    "SAP": [
      [
        "",
        "SAP"
      ]
    ],
    "Salesforce": [
      [
        "",
        "SalesForce"
      ]
    ],
    "Octime": [
      [
        "",
        "Octime"
      ]
    ],
    "Dashdoc": [
      [
        "",
        "Dashdoc"
      ]
    ],
    "Esker": [
      [
        "",
        "Esker"
      ]
    ],
    "CarCutter": [
      [
        "",
        "Carcutter"
      ]
    ],
    "Customer Portal": [
      [
        "",
        "CP"
      ]
    ],
    "Extranet": [
      [
        "",
        "Extranet"
      ]
    ],
    "VPauto Live": [
      [
        "",
        "Live"
      ]
    ],
    "Matériel et connexion": [
      [
        "Ordinateur, écran ou accessoire",
        "Matériel"
      ],
      [
        "Imprimante ou scanner",
        "Matériel"
      ],
      [
        "Wi-Fi ou réseau",
        "Infra/Réseau"
      ],
      [
        "Bureau à distance",
        "RDS"
      ],
      [
        "Téléphone ou casque",
        "Matériel"
      ]
    ],
    "Sécurité informatique": [
      [
        "",
        "Cybersécurité"
      ]
    ],
    "Photos": [
      [
        "",
        "Photos"
      ]
    ],
    "Statistiques et rapports": [
      [
        "",
        "Reporting"
      ]
    ],
    "Logiciel non listé": [
      [
        "",
        "Autre Software"
      ]
    ],
    "Je ne sais pas": [
      [
        "",
        ""
      ]
    ]
  },
  "topics": [
    "Adjudication",
    "Acheteur",
    "Alphabet",
    "Appli Parc",
    "Archivage",
    "Création de véhicule",
    "CPortal",
    "Dashdoc",
    "Décompte de vente",
    "Doublon dossier",
    "Facture Acheteur",
    "Import Etincelle",
    "Inspection",
    "Intégration des docs",
    "Invendu/réaffectation",
    "Licence",
    "Loting",
    "Menu - Vue - Champs",
    "Missiv",
    "Modèle d’impression Carbone",
    "OptimVO",
    "Paiement",
    "Publication",
    "PV",
    "Salesforce",
    "UPC",
    "Valeur des véhicules",
    "Vendeur",
    "Vente",
    "Autre"
  ]
}
JSON, true, 16, JSON_THROW_ON_ERROR);
