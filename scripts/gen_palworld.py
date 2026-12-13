#!/usr/bin/env python3
"""Generates palworld.json (DSL v1) for game-world-settings. Defaults: DefaultPalWorldSettings.ini 1.0 (gist Happyllama25 2026-10-19, palpedia.io)."""
import json, re
from pathlib import Path

DEFAULT_LINE = 'Difficulty=None,RandomizerType=None,RandomizerSeed="",bIsRandomizerPalLevelRandom=False,DayTimeSpeedRate=1.000000,NightTimeSpeedRate=1.000000,ExpRate=1.000000,PalCaptureRate=1.000000,PalSpawnNumRate=1.000000,PalDamageRateAttack=1.000000,PalDamageRateDefense=1.000000,PlayerDamageRateAttack=1.000000,PlayerDamageRateDefense=1.000000,PlayerStomachDecreaceRate=1.000000,PlayerStaminaDecreaceRate=1.000000,PlayerAutoHPRegeneRate=1.000000,PlayerAutoHpRegeneRateInSleep=1.000000,PalStomachDecreaceRate=1.000000,PalStaminaDecreaceRate=1.000000,PalAutoHPRegeneRate=1.000000,PalAutoHpRegeneRateInSleep=1.000000,BuildObjectHpRate=1.000000,BuildObjectDamageRate=1.000000,BuildObjectDeteriorationDamageRate=1.000000,CollectionDropRate=1.000000,CollectionObjectHpRate=1.000000,CollectionObjectRespawnSpeedRate=1.000000,EnemyDropItemRate=1.000000,DeathPenalty=Item,bEnablePlayerToPlayerDamage=False,bEnableFriendlyFire=False,bEnableInvaderEnemy=True,bActiveUNKO=False,bEnableAimAssistPad=True,bEnableAimAssistKeyboard=False,DropItemMaxNum=3000,PhysicsActiveDropItemMaxNum=-1,DropItemMaxNum_UNKO=100,BaseCampMaxNum=128,BaseCampWorkerMaxNum=15,DropItemAliveMaxHours=1.000000,bAutoResetGuildNoOnlinePlayers=False,AutoResetGuildTimeNoOnlinePlayers=72.000000,GuildPlayerMaxNum=20,BaseCampMaxNumInGuild=4,PalEggDefaultHatchingTime=1.000000,WorkSpeedRate=1.000000,AutoSaveSpan=30.000000,bIsMultiplay=False,bIsPvP=False,bHardcore=False,bPalLost=False,bCharacterRecreateInHardcore=False,bCanPickupOtherGuildDeathPenaltyDrop=False,bEnableNonLoginPenalty=True,bEnableFastTravel=True,bEnableFastTravelOnlyBaseCamp=False,bIsStartLocationSelectByMap=False,bExistPlayerAfterLogout=False,bEnableDefenseOtherGuildPlayer=False,bInvisibleOtherGuildBaseCampAreaFX=False,bBuildAreaLimit=False,ItemWeightRate=1.000000,CoopPlayerMaxNum=4,ServerPlayerMaxNum=32,ServerName="Default Palworld Server",ServerDescription="",AdminPassword="",ServerPassword="",bAllowClientMod=True,PublicPort=8211,PublicIP="",RCONEnabled=False,RCONPort=25575,Region="",bUseAuth=True,BanListURL="https://b.palworldgame.com/api/banlist.txt",RESTAPIEnabled=False,RESTAPIPort=8212,bShowPlayerList=False,ChatPostLimitPerMinute=30,CrossplayPlatforms=(Steam,Xbox,PS5,Mac),bIsUseBackupSaveData=True,LogFormatType=Text,bIsShowJoinLeftMessage=True,SupplyDropSpan=180,EnablePredatorBossPal=True,MaxBuildingLimitNum=0,MaxBuildingLimitNumPerPlayer=0,ServerReplicatePawnCullDistance=15000.000000,bAllowGlobalPalboxExport=True,bAllowGlobalPalboxImport=False,EquipmentDurabilityDamageRate=1.000000,ItemContainerForceMarkDirtyInterval=1.000000,PlayerDataPalStorageUpdateCheckTickInterval=1.000000,ItemCorruptionMultiplier=1.000000,MonsterFarmActionSpeedRate=1.000000,FishingDifficultyRate=1.000000,DenyTechnologyList=,GuildRejoinCooldownMinutes=0,AutoTransferMasterCheckIntervalSeconds=3600.000000,AutoTransferMasterThresholdDays=14,MaxGuildsPerFrame=10,BlockRespawnTime=5.000000,RespawnPenaltyDurationThreshold=0.000000,RespawnPenaltyTimeScale=2.000000,bDisplayPvPItemNumOnWorldMap_BaseCamp=False,bDisplayPvPItemNumOnWorldMap_Player=False,AdditionalDropItemWhenPlayerKillingInPvPMode="PlayerDropItem",AdditionalDropItemNumWhenPlayerKillingInPvPMode=1,bAdditionalDropItemWhenPlayerKillingInPvPMode=False,bEnableVoiceChat=False,VoiceChatMaxVolumeDistance=3000.000000,VoiceChatZeroVolumeDistance=15000.000000,bAllowEnhanceStat_Health=True,bAllowEnhanceStat_Attack=True,bAllowEnhanceStat_Stamina=True,bAllowEnhanceStat_Weight=True,bAllowEnhanceStat_WorkSpeed=True,bEnableBuildingPlayerUIdDisplay=False,BuildingNameDisplayCacheTTLSeconds=60,bAllowEnemyCampSpawnNearBaseCamp=False'

def split_top(s):
    out, buf, depth, q = [], "", 0, False
    for ch in s:
        if ch == '"': q = not q
        if not q:
            if ch == '(': depth += 1
            elif ch == ')': depth -= 1
            elif ch == ',' and depth == 0:
                out.append(buf); buf = ""; continue
        buf += ch
    out.append(buf)
    return out

DEFAULTS = {}
for part in split_top(DEFAULT_LINE):
    k, v = part.split("=", 1)
    DEFAULTS[k] = v

# Env vars that PalworldServerConfigParser (egg startup, v1.0.24) copies into the INI when present.
PARSER_ENV = {
 "Difficulty":"DIFFICULTY","DayTimeSpeedRate":"DAY_TIME_SPEED_RATE","NightTimeSpeedRate":"NIGHT_TIME_SPEED_RATE","ExpRate":"EXP_RATE",
 "PalCaptureRate":"PAL_CAPTURE_RATE","PalSpawnNumRate":"PAL_SPAWN_NUM_RATE","PalDamageRateAttack":"PAL_DAMAGE_RATE_ATTACK",
 "PalDamageRateDefense":"PAL_DAMAGE_RATE_DEFENSE","PlayerDamageRateAttack":"PLAYER_DAMAGE_RATE_ATTACK","PlayerDamageRateDefense":"PLAYER_DAMAGE_RATE_DEFENSE",
 "PlayerStomachDecreaceRate":"PLAYER_STOMACH_DECREACE_RATE","PlayerStaminaDecreaceRate":"PLAYER_STAMINA_DECREACE_RATE",
 "PlayerAutoHPRegeneRate":"PLAYER_AUTO_HP_REGENE_RATE","PlayerAutoHpRegeneRateInSleep":"PLAYER_AUTO_HP_REGENE_RATE_IN_SLEEP",
 "PalStomachDecreaceRate":"PAL_STOMACH_DECREACE_RATE","PalStaminaDecreaceRate":"PAL_STAMINA_DECREACE_RATE","PalAutoHPRegeneRate":"PAL_AUTO_HP_REGENE_RATE",
 "PalAutoHpRegeneRateInSleep":"PAL_AUTO_HP_REGENE_RATE_IN_SLEEP","BuildObjectDamageRate":"BUILD_OBJECT_DAMAGE_RATE",
 "BuildObjectDeteriorationDamageRate":"BUILD_OBJECT_DETERIORATION_DAMAGE_RATE","CollectionDropRate":"COLLECTION_DROP_RATE",
 "CollectionObjectHpRate":"COLLECTION_OBJECT_HP_RATE","CollectionObjectRespawnSpeedRate":"COLLECTION_OBJECT_RESPAWN_SPEED_RATE",
 "EnemyDropItemRate":"ENEMY_DROP_ITEM_RATE","DeathPenalty":"DEATH_PENALTY","bEnablePlayerToPlayerDamage":"ENABLE_PLAYER_TO_PLAYER_DAMAGE",
 "bEnableFriendlyFire":"ENABLE_FRIENDLY_FIRE","bEnableInvaderEnemy":"ENABLE_ENEMY","bActiveUNKO":"ACTIVE_UNKO",
 "bEnableAimAssistPad":"ENABLE_AIM_ASSIST_PAD","bEnableAimAssistKeyboard":"ENABLE_AIM_ASSIST_KEYBOARD","DropItemMaxNum":"DROP_ITEM_MAX_NUM",
 "DropItemMaxNum_UNKO":"DROP_ITEM_MAX_NUM_UNKO","BaseCampMaxNum":"BASE_CAMP_MAX_NUM","BaseCampWorkerMaxNum":"BASE_CAMP_WORKER_MAX_NUM",
 "DropItemAliveMaxHours":"DROP_ITEM_ALIVE_MAX_HOURS","bAutoResetGuildNoOnlinePlayers":"AUTO_RESET_GUILD_NO_ONLINE_PLAYERS",
 "AutoResetGuildTimeNoOnlinePlayers":"AUTO_RESET_GUILD_TIME_NO_ONLINE_PLAYERS","GuildPlayerMaxNum":"GUILD_PLAYER_MAX_NUM",
 "BaseCampMaxNumInGuild":"BASE_CAMP_MAX_NUM_IN_GUILD","PalEggDefaultHatchingTime":"PAL_EGG_DEFAULT_HATCHING_TIME","WorkSpeedRate":"WORK_SPEED_RATE",
 "bIsMultiplay":"IS_MULTIPLAY","bIsPvP":"IS_PVP","bCanPickupOtherGuildDeathPenaltyDrop":"CAN_PICKUP_OTHER_GUILD_DEATH_PENALTY_DROP",
 "bEnableNonLoginPenalty":"ENABLE_NON_LOGIN_PENALTY","bEnableFastTravel":"ENABLE_FAST_TRAVEL","bIsStartLocationSelectByMap":"IS_START_LOCATION_SELECT_BY_MAP",
 "bExistPlayerAfterLogout":"EXIST_PLAYER_AFTER_LOGOUT","bEnableDefenseOtherGuildPlayer":"ENABLE_DEFENSE_OTHER_GUILD_PLAYER",
 "CoopPlayerMaxNum":"COOP_PLAYER_MAX_NUM","ServerPlayerMaxNum":"MAX_PLAYERS","ServerName":"SERVER_NAME","ServerDescription":"SERVER_DESCRIPTION",
 "ServerPassword":"SERVER_PASSWORD","AdminPassword":"ADMIN_PASSWORD","PublicPort":"SERVER_PORT","RCONPort":"RCON_PORT","RCONEnabled":"RCON_ENABLE",
 "bUseAuth":"USE_AUTH","BanListURL":"BAN_LIST_URL","Region":"SERVER_REGION","bShowPlayerList":"SHOW_PLAYER_LIST","RESTAPIEnabled":"REST_API_ENABLED",
 "RESTAPIPort":"REST_API_PORT","bIsUseBackupSaveData":"USE_BACKUP_SAVE_DATA","LogFormatType":"LOG_FORMAT_TYPE","SupplyDropSpan":"SUPPLY_DROP_SPAN",
 "ChatPostLimitPerMinute":"CHAT_POST_LIMIT","bInvisibleOtherGuildBaseCampAreaFX":"INVISIBLE_OTHER_GUILD_BASE","AutoSaveSpan":"AUTO_SAVE_SPAN",
 "RandomizerType":"RANDOMIZER_TYPE","RandomizerSeed":"RANDOMIZER_SEED","BuildObjectHpRate":"BUILD_OBJECT_HP_RATE","bHardcore":"HARDCORE",
 "bPalLost":"PAL_LOST","bBuildAreaLimit":"BUILD_AREA_LIMIT","ItemWeightRate":"ITEM_WEIGHT_RATE","EnablePredatorBossPal":"ENABLE_PREDATOR_BOSS_PAL",
 "MaxBuildingLimitNum":"MAX_BUILDING_LIMIT_NUM","ServerReplicatePawnCullDistance":"SERVER_REPLICATE_PAWN_CULL_DISTANCE",
 "bIsRandomizerPalLevelRandom":"IS_RANDOMIZER_PAL_LEVEL_RANDOM","bAllowGlobalPalboxExport":"ALLOW_GLOBAL_PALBOX_EXPORT",
 "bAllowGlobalPalboxImport":"ALLOW_GLOBAL_PALBOX_IMPORT","bCharacterRecreateInHardcore":"CHARACTER_RECREATE_IN_HARDCORE",
 "EquipmentDurabilityDamageRate":"EQUIPMENT_DURABILITY_DAMAGE_RATE","ItemContainerForceMarkDirtyInterval":"ITEM_CONTAINER_FORCE_MARK_DIRTY_INTERVAL",
 "ItemCorruptionMultiplier":"ITEM_CORRUPTION_MULTIPLIER","CrossplayPlatforms":"CROSSPLAY_PLATFORMS",
}
EGG_SET = {"ServerPlayerMaxNum","AdminPassword","PublicIP","ServerName","ServerPassword","RCONPort","RCONEnabled","ServerDescription","CrossplayPlatforms","PublicPort"}

def L(en, pt): return {"en": en, "pt-BR": pt}

def logical_default(k):
    v = DEFAULTS[k]
    if v in ("True","False"): return v == "True"
    if v.startswith('"') and v.endswith('"'): return v[1:-1]
    if k == "CrossplayPlatforms": return [x for x in v.strip("()").split(",") if x]
    if k == "DenyTechnologyList": return []
    try:
        if "." in v: return float(v)
        return int(v)
    except ValueError:
        return v

def codec_for(k, ftype):
    v = DEFAULTS[k]
    if v in ("True","False"): return "bool_true_false"
    if k in ("CrossplayPlatforms",): return "paren_list"
    if k == "DenyTechnologyList": return "paren_list_quoted"
    if v.startswith('"'): return "quoted_string"
    if "." in v and re.fullmatch(r"-?\d+\.\d+", v): return "float_fixed6"
    if re.fullmatch(r"-?\d+", v): return "integer"
    return "enum" if ftype == "select" else "raw_string"

def rate(minv, maxv, step=0.1):
    return {"min": minv, "max": maxv, "step": step, "precision": 1}

RANGE_NOTE = "Slider range from palworld.wiki.gg World Settings (v0.7.1); confirm in the 1.0 client."

# key: (type, en, pt, constraints|None, extra dict)
F = {}
def f(key, type_, en, pt, constraints=None, desc=None, **extra):
    F[key] = dict(type=type_, label=L(en, pt), constraints=constraints, desc=desc, extra=extra)

# ---- Progression rates
f("ExpRate","slider","EXP rate","Taxa de EXP",rate(0.1,20),L("Multiplies all experience gained by players and Pals.","Multiplica toda a experiência ganha por jogadores e Pals."))
f("PalCaptureRate","slider","Pal capture rate","Taxa de captura de Pals",rate(0.5,2),L("Multiplies the catch chance of every sphere throw.","Multiplica a chance de captura de cada esfera lançada."))
f("EnemyDropItemRate","slider","Enemy drop rate","Taxa de itens derrubados por inimigos",rate(0.5,3),L("Multiplies item drops from defeated Pals and humans.","Multiplica os itens derrubados por Pals e humanos derrotados."))
f("CollectionDropRate","slider","Gathering drop rate","Taxa de itens coletáveis",rate(0.5,3),L("Multiplies yields from trees, rocks and other nodes.","Multiplica o que se obtém de árvores, pedras e outros recursos."))
f("PalEggDefaultHatchingTime","slider","Egg hatch time","Tempo de incubação de ovos",{"min":0,"max":240,"step":0.5,"precision":1,"scale":[{"percent":0,"value":0,"step":0.5},{"percent":30,"value":2,"step":1},{"percent":65,"value":24,"step":6},{"percent":100,"value":240}]},
  L("Time for a huge egg to hatch; smaller eggs scale down from it. In 1.0 the shipped default is 1 and presets use 0.5 / 1 / 2.","Tempo para chocar um ovo enorme; ovos menores escalam a partir dele. Na 1.0 o padrão distribuído é 1 e os presets usam 0,5 / 1 / 2."),
  notes="Unit/range ambiguous in 1.0: official server docs still say 'hours', wiki 0.7.1 slider 0-240 h, but 1.0 default is 1.000000 and presets are x0.5/x1/x2. Verify in-game.")
# ---- Combat
f("PlayerDamageRateAttack","slider","Player damage dealt","Dano causado pelo jogador",rate(0.1,5),L("Multiplies damage players deal.","Multiplica o dano causado pelos jogadores."))
f("PlayerDamageRateDefense","slider","Player damage taken","Dano recebido pelo jogador",rate(0.1,5),L("Multiplies damage players receive.","Multiplica o dano recebido pelos jogadores."))
f("PalDamageRateAttack","slider","Pal damage dealt","Dano causado pelos Pals",rate(0.1,5),L("Multiplies damage Pals deal.","Multiplica o dano causado pelos Pals."))
f("PalDamageRateDefense","slider","Pal damage taken","Dano recebido pelos Pals",rate(0.1,5),L("Multiplies damage Pals receive.","Multiplica o dano recebido pelos Pals."))
f("PalSpawnNumRate","slider","Pal spawn count","Quantidade de Pals que aparecem",rate(0.5,3),L("Multiplies how many wild Pals spawn. Affects performance.","Multiplica quantos Pals selvagens aparecem. Afeta o desempenho."))
f("bEnableInvaderEnemy","toggle","Base raids","Invasões à base",None,L("Whether raid parties attack your base.","Define se grupos de invasores atacam sua base."))
# ---- Survival
f("PlayerStomachDecreaceRate","slider","Player hunger drain","Consumo de fome do jogador",rate(0.1,5))
f("PlayerStaminaDecreaceRate","slider","Player stamina drain","Consumo de vigor do jogador",rate(0.1,5))
f("PlayerAutoHPRegeneRate","slider","Player HP regen","Regeneração de vida do jogador",rate(0.1,5))
f("PlayerAutoHpRegeneRateInSleep","slider","Player HP regen while sleeping","Regeneração de vida do jogador dormindo",rate(0.1,5))
f("PalStomachDecreaceRate","slider","Pal hunger drain","Consumo de fome dos Pals",rate(0.1,5))
f("PalStaminaDecreaceRate","slider","Pal stamina drain","Consumo de vigor dos Pals",rate(0.1,5))
f("PalAutoHPRegeneRate","slider","Pal HP regen","Regeneração de vida dos Pals",rate(0.1,5))
f("PalAutoHpRegeneRateInSleep","slider","Pal HP regen in Palbox","Regeneração de vida dos Pals na Palbox",rate(0.1,5))
# ---- World and base
f("DayTimeSpeedRate","slider","Day speed","Velocidade do dia",rate(0.1,5),L("Higher values make daytime pass faster.","Valores maiores fazem o dia passar mais rápido."))
f("NightTimeSpeedRate","slider","Night speed","Velocidade da noite",rate(0.1,5),L("Higher values make night pass faster.","Valores maiores fazem a noite passar mais rápido."))
f("CollectionObjectHpRate","slider","Gatherable object HP","Vida dos objetos coletáveis",rate(0.5,3))
f("CollectionObjectRespawnSpeedRate","slider","Gatherable object respawn interval","Intervalo de reaparecimento dos coletáveis",rate(0.5,3),L("Higher is slower.","Quanto maior, mais lento."))
f("BuildObjectHpRate","slider","Structure HP","Vida das estruturas",rate(0.5,3),notes="Range not documented for this key; assumed same as BuildObjectDamageRate.")
f("BuildObjectDamageRate","slider","Structure damage taken","Dano recebido pelas estruturas",rate(0.5,3))
f("BuildObjectDeteriorationDamageRate","slider","Structure decay","Deterioração das estruturas",rate(0,10),L("0 means no deterioration.","0 significa sem deterioração."))
f("BaseCampWorkerMaxNum","number","Max Pals working at base","Máx. de Pals trabalhando na base",{"min":1,"max":50,"step":1})
f("SupplyDropSpan","number","Supply drop interval","Intervalo de entrega de suprimentos",{"min":1,"step":1,"unit":L("minutes","minutos")})
# ---- Death and hardcore
f("DeathPenalty","select","Death penalty","Penalidade de morte",{"options":[
   {"value":"None","label":L("No drops","Não derruba nada")},
   {"value":"Item","label":L("Drop all items except equipment","Derruba todos os itens, exceto equipamentos")},
   {"value":"ItemAndEquipment","label":L("Drop all items","Derruba todos os itens")},
   {"value":"EquipmentAndItemAndRandomPal","label":L("Drop all items and one random Pal on team","Derruba todos os itens e um Pal aleatório da equipe")},
   {"value":"All","label":L("Drop all items and all Pals on team","Derruba todos os itens e todos os Pals da equipe")}]},
  notes="EquipmentAndItemAndRandomPal is reported by palworld-db.com; official docs list only None/Item/ItemAndEquipment/All. Verify in-game.")
f("bHardcore","toggle","Hardcore","Hardcore",None,L("Characters cannot respawn after death.","Personagens não podem renascer após morrer."))
f("bPalLost","toggle","Pal permadeath","Morte permanente de Pals",None,L("Pals that die are gone permanently.","Pals que morrem são perdidos permanentemente."))
f("bCharacterRecreateInHardcore","toggle","Allow character recreation in Hardcore","Permitir recriar personagem no Hardcore")
# ---- Multiplayer
f("GuildPlayerMaxNum","number","Max guild members","Máx. de membros por guilda",{"min":1,"max":100,"step":1})
f("bAllowGlobalPalboxExport","toggle","Global Palbox export","Exportar para a Palbox Global")
f("bAllowGlobalPalboxImport","toggle","Global Palbox import","Importar da Palbox Global")
f("DropItemMaxNum","number","Max dropped items","Máx. de itens derrubados no mundo",{"min":0,"max":5000,"step":1})
# ---- Advanced
f("Difficulty","readonly","Difficulty (legacy)","Dificuldade (legado)",notes="Legacy key; 1.0 default None.")
f("WorkSpeedRate","slider","Work speed","Velocidade de trabalho",rate(0.1,5))
f("ItemWeightRate","slider","Item weight","Peso dos itens",rate(0,10))
f("EquipmentDurabilityDamageRate","slider","Equipment durability loss","Perda de durabilidade dos equipamentos",rate(0,5))
f("ItemCorruptionMultiplier","slider","Item decay rate","Taxa de deterioração dos itens",rate(0,10))
f("MonsterFarmActionSpeedRate","slider","Ranch production speed","Velocidade de produção do Rancho",rate(0.5,3))
f("FishingDifficultyRate","slider","Fishing difficulty","Dificuldade da pesca",{"min":0.1,"max":1,"step":0.1,"precision":1})
f("EnablePredatorBossPal","toggle","Enable Predator Pals","Ativar Pals Predadores")
f("bEnableFastTravel","toggle","Enable fast travel","Ativar viagem rápida")
f("bEnableFastTravelOnlyBaseCamp","toggle","Fast travel only between bases","Viagem rápida só entre bases",dependsOn={"field":"bEnableFastTravel","equals":True})
f("bIsStartLocationSelectByMap","toggle","Choose starting location on map","Escolher local inicial no mapa")
f("bBuildAreaLimit","toggle","Restrict building near structures","Restringir construção perto de estruturas")
f("bAllowEnemyCampSpawnNearBaseCamp","toggle","Allow enemy camps near bases","Permitir acampamentos inimigos perto das bases")
f("MaxBuildingLimitNum","number","Building limit (0 = unlimited)","Limite de construções (0 = ilimitado)",{"min":0,"step":1,"zeroLabel":L("Unlimited","Ilimitado")})
f("MaxBuildingLimitNumPerPlayer","number","Building limit per player (0 = unlimited)","Limite de construções por jogador (0 = ilimitado)",{"min":0,"step":1,"zeroLabel":L("Unlimited","Ilimitado")})
f("bEnableBuildingPlayerUIdDisplay","toggle","Show builder's player ID on structures","Mostrar ID do construtor nas estruturas")
f("BuildingNameDisplayCacheTTLSeconds","number","Building name display cache TTL","TTL do cache de nomes de construções",{"min":0,"step":1,"unit":L("seconds","segundos")},advanced=True)
f("BaseCampMaxNum","number","Total bases on server","Total de bases no servidor",{"min":0,"step":1})
f("BaseCampMaxNumInGuild","number","Max bases per guild","Máx. de bases por guilda",{"min":1,"max":10,"step":1})
f("bAutoResetGuildNoOnlinePlayers","toggle","Auto-delete guilds with no logins","Excluir automaticamente guildas sem login")
f("AutoResetGuildTimeNoOnlinePlayers","number","Time until offline guilds are deleted","Tempo até excluir guildas offline",{"min":0,"step":1,"unit":L("hours","horas")},dependsOn={"field":"bAutoResetGuildNoOnlinePlayers","equals":True})
f("GuildRejoinCooldownMinutes","number","Guild rejoin cooldown","Espera para voltar a uma guilda",{"min":0,"step":1,"unit":L("minutes","minutos")})
f("AutoTransferMasterCheckIntervalSeconds","number","Guild master auto-transfer check interval","Intervalo de verificação de transferência de líder",{"min":0,"step":1,"unit":L("seconds","segundos")},advanced=True)
f("AutoTransferMasterThresholdDays","number","Guild master auto-transfer threshold","Prazo para transferência automática de líder",{"min":0,"step":1,"unit":L("days","dias")})
f("MaxGuildsPerFrame","number","Max guilds processed per frame","Máx. de guildas processadas por quadro",{"min":1,"step":1},advanced=True)
f("bInvisibleOtherGuildBaseCampAreaFX","toggle","Hide other guilds' base area circles","Ocultar círculos de área de bases de outras guildas")
f("bEnableAimAssistPad","toggle","Aim assist (controller)","Assistência de mira (controle)")
f("bEnableAimAssistKeyboard","toggle","Aim assist (keyboard/mouse)","Assistência de mira (teclado/mouse)")
f("bAllowEnhanceStat_Health","toggle","Allow stat points: HP","Permitir pontos de atributo: Vida")
f("bAllowEnhanceStat_Attack","toggle","Allow stat points: Attack","Permitir pontos de atributo: Ataque")
f("bAllowEnhanceStat_Stamina","toggle","Allow stat points: Stamina","Permitir pontos de atributo: Vigor")
f("bAllowEnhanceStat_Weight","toggle","Allow stat points: Carry weight","Permitir pontos de atributo: Peso")
f("bAllowEnhanceStat_WorkSpeed","toggle","Allow stat points: Work speed","Permitir pontos de atributo: Trabalho")
for k,en,pt in [("bAllowEnhanceStat_Health",0,0)]: pass
f("bIsPvP","toggle","Enable PvP","Ativar PvP")
f("bEnablePlayerToPlayerDamage","toggle","Player-to-player damage","Dano entre jogadores")
f("bEnableFriendlyFire","toggle","Friendly fire","Fogo amigo")
f("bEnableDefenseOtherGuildPlayer","toggle","Allow defending other guilds' players","Permitir defender jogadores de outras guildas")
f("bCanPickupOtherGuildDeathPenaltyDrop","toggle","Pick up other guilds' death drops","Pegar itens de morte de outras guildas")
f("bDisplayPvPItemNumOnWorldMap_BaseCamp","toggle","Show PvP items in bases on map","Mostrar itens de PvP das bases no mapa")
f("bDisplayPvPItemNumOnWorldMap_Player","toggle","Show players and PvP items on map","Mostrar jogadores e itens de PvP no mapa")
f("bAdditionalDropItemWhenPlayerKillingInPvPMode","toggle","Extra item drop on PvP kill","Item extra ao matar jogador no PvP")
f("AdditionalDropItemWhenPlayerKillingInPvPMode","text","Extra PvP drop item ID","ID do item extra no PvP",{"pattern":"^[A-Za-z0-9_]+$"},dependsOn={"field":"bAdditionalDropItemWhenPlayerKillingInPvPMode","equals":True})
f("AdditionalDropItemNumWhenPlayerKillingInPvPMode","number","Extra PvP drop amount","Quantidade do item extra no PvP",{"min":0,"step":1},dependsOn={"field":"bAdditionalDropItemWhenPlayerKillingInPvPMode","equals":True})
f("bExistPlayerAfterLogout","toggle","Players sleep in place after logout","Jogadores dormem no local ao sair")
f("bEnableNonLoginPenalty","toggle","Non-login penalty","Penalidade por falta de login")
f("bIsMultiplay","toggle","Multiplay (co-op invite)","Multijogador (convite co-op)",advanced=True)
f("CoopPlayerMaxNum","number","Co-op player limit","Limite de jogadores co-op",{"min":1,"step":1},advanced=True)
f("BlockRespawnTime","number","Respawn cooldown","Espera para renascer",{"min":0,"step":1,"unit":L("seconds","segundos")})
f("RespawnPenaltyDurationThreshold","number","Respawn penalty survival threshold","Limite de sobrevivência da penalidade de renascimento",{"min":0,"step":1,"unit":L("seconds","segundos")},advanced=True)
f("RespawnPenaltyTimeScale","number","Respawn cooldown multiplier","Multiplicador da espera para renascer",{"min":0,"step":0.1,"precision":1},advanced=True)
f("RandomizerType","select","Pal spawn randomizer","Aleatorização de aparição de Pals",{"options":[
   {"value":"None","label":L("No randomization","Sem aleatorização")},
   {"value":"Region","label":L("Randomize per region","Aleatorizar por região")},
   {"value":"All","label":L("Fully randomized","Totalmente aleatório")}]},lockedAfterCreation=True)
f("RandomizerSeed","text","Randomizer seed","Semente da aleatorização",None,lockedAfterCreation=True,dependsOn={"field":"RandomizerType","notEquals":"None"})
f("bIsRandomizerPalLevelRandom","toggle","Fully random wild Pal levels","Níveis de Pals selvagens totalmente aleatórios",dependsOn={"field":"RandomizerType","notEquals":"None"})
f("DenyTechnologyList","text","Disabled technologies","Tecnologias desativadas",None,L("Technology IDs, comma-separated.","IDs de tecnologias, separados por vírgula."),advanced=True)
f("bEnableVoiceChat","toggle","In-game voice chat","Chat de voz no jogo")
f("VoiceChatMaxVolumeDistance","number","Voice chat full-volume distance","Distância de volume máximo do chat de voz",{"min":0,"step":100},advanced=True)
f("VoiceChatZeroVolumeDistance","number","Voice chat zero-volume distance","Distância de volume zero do chat de voz",{"min":0,"step":100},advanced=True)
f("DropItemAliveMaxHours","number","Dropped item lifetime","Tempo de vida de itens derrubados",{"min":0,"step":0.5,"precision":1,"unit":L("hours","horas")})
f("DropItemMaxNum_UNKO","number","UNKO drop limit","Limite de itens UNKO derrubados",{"min":0,"step":1},advanced=True)
f("bActiveUNKO","toggle","Activate UNKO","Ativar UNKO",advanced=True)
f("PhysicsActiveDropItemMaxNum","number","Physics-enabled dropped items (-1 = default)","Itens derrubados com física (-1 = padrão)",{"min":-1,"step":1},advanced=True)
f("AutoSaveSpan","number","Auto-save interval","Intervalo de salvamento automático",{"min":0,"step":1,"unit":L("seconds","segundos")})
f("bIsUseBackupSaveData","toggle","World backups","Backups do mundo")
f("ServerReplicatePawnCullDistance","number","Pal sync distance","Distância de sincronização de Pals",{"min":5000,"max":15000,"step":100,"unit":L("cm","cm")},advanced=True)
f("ItemContainerForceMarkDirtyInterval","number","Container re-sync interval","Intervalo de ressincronização de contêineres",{"min":0,"step":0.1,"precision":1,"unit":L("seconds","segundos")},advanced=True)
f("PlayerDataPalStorageUpdateCheckTickInterval","number","Pal storage update check interval","Intervalo de verificação do armazenamento de Pals",{"min":0,"step":0.1,"precision":1,"unit":L("seconds","segundos")},advanced=True)
f("bAllowClientMod","toggle","Allow players with mods","Permitir jogadores com mods")
f("bShowPlayerList","toggle","Show player list in ESC menu","Mostrar lista de jogadores no menu ESC")
f("bIsShowJoinLeftMessage","toggle","Show join/leave messages","Mostrar mensagens de entrada/saída")
f("ChatPostLimitPerMinute","number","Chat messages per minute","Mensagens de chat por minuto",{"min":0,"step":1})
f("bUseAuth","toggle","Platform authentication","Autenticação da plataforma",advanced=True)
f("Region","text","Server region label","Rótulo de região do servidor",advanced=True)
f("BanListURL","text","Ban list URL","URL da lista de banidos",advanced=True)
f("LogFormatType","select","Log format","Formato de log",{"options":[{"value":"Text","label":L("Text","Texto")},{"value":"Json","label":L("JSON","JSON")}]},advanced=True)
f("RESTAPIEnabled","toggle","REST API","API REST",advanced=True)
f("RESTAPIPort","number","REST API port","Porta da API REST",{"min":1,"max":65535,"step":1},advanced=True)
# egg managed
f("ServerName","text","Server name","Nome do servidor",{"maxLength":64})
f("ServerDescription","text","Server description","Descrição do servidor",{"maxLength":128})
f("ServerPassword","text","Server password","Senha do servidor",None,sensitive=True)
f("AdminPassword","text","Admin password","Senha de administrador",None,sensitive=True)
f("ServerPlayerMaxNum","number","Max players","Máx. de jogadores",{"min":1,"max":32,"step":1})
f("CrossplayPlatforms","multiselect","Crossplay platforms","Plataformas de crossplay",{"options":[{"value":p,"label":L(p,p)} for p in ["Steam","Xbox","PS5","Mac"]]})
f("PublicIP","text","Public IP","IP público",advanced=True)
f("PublicPort","number","Public port","Porta pública",{"min":1,"max":65535,"step":1},advanced=True)
f("RCONEnabled","toggle","RCON enabled","RCON ativado",advanced=True)
f("RCONPort","number","RCON port","Porta RCON",{"min":1,"max":65535,"step":1},advanced=True)

missing = set(DEFAULTS) - set(F)
extra = set(F) - set(DEFAULTS)
assert not missing and not extra, (missing, extra)

def build_field(k):
    d = F[k]
    t = d["type"]
    out = {"id": k, "binding": {"storage": "palworld_ini", "key": k, "codec": codec_for(k, t)}, "type": t, "label": d["label"]}
    if d["desc"]: out["description"] = d["desc"]
    out["default"] = logical_default(k)
    if d["constraints"]: out["constraints"] = d["constraints"]
    envs = []
    if k in PARSER_ENV: envs.append(PARSER_ENV[k])
    if k == "PublicIP": envs = ["PUBLIC_IP", "SERVER_IP"]
    if envs:
        m = {"env": envs[0] if len(envs) == 1 else envs, "behavior": "readonly"}
        if k in EGG_SET:
            m["message"] = L("Managed by the egg's startup variables; change it on the Startup page.", "Gerenciado pelas variáveis de inicialização do egg; altere na página Inicialização.")
        out["managedByEnv"] = m
    for kk, vv in d["extra"].items():
        out[kk] = vv
    return out

LAYOUT = [
 ("progression", L("Progression rates","Taxas de progressão"), [("main", None, ["ExpRate","PalCaptureRate","EnemyDropItemRate","CollectionDropRate","PalEggDefaultHatchingTime"])]),
 ("combat", L("Combat","Combate"), [("main", None, ["PlayerDamageRateAttack","PlayerDamageRateDefense","PalDamageRateAttack","PalDamageRateDefense","PalSpawnNumRate","bEnableInvaderEnemy"])]),
 ("survival", L("Survival","Sobrevivência"), [
    ("player", L("Player","Jogador"), ["PlayerStomachDecreaceRate","PlayerStaminaDecreaceRate","PlayerAutoHPRegeneRate","PlayerAutoHpRegeneRateInSleep"]),
    ("pals", L("Pals","Pals"), ["PalStomachDecreaceRate","PalStaminaDecreaceRate","PalAutoHPRegeneRate","PalAutoHpRegeneRateInSleep"])]),
 ("world_base", L("World and base","Mundo e base"), [
    ("time", L("Time","Tempo"), ["DayTimeSpeedRate","NightTimeSpeedRate"]),
    ("gathering", L("Gathering","Coleta"), ["CollectionObjectHpRate","CollectionObjectRespawnSpeedRate"]),
    ("structures", L("Structures","Estruturas"), ["BuildObjectHpRate","BuildObjectDamageRate","BuildObjectDeteriorationDamageRate"]),
    ("base", L("Base","Base"), ["BaseCampWorkerMaxNum","SupplyDropSpan"])]),
 ("death_hardcore", L("Death and hardcore","Morte e hardcore"), [("main", None, ["DeathPenalty","bHardcore","bPalLost","bCharacterRecreateInHardcore"])]),
 ("multiplayer", L("Multiplayer","Multijogador"), [("main", None, ["GuildPlayerMaxNum","bAllowGlobalPalboxExport","bAllowGlobalPalboxImport","DropItemMaxNum"])]),
 ("advanced", L("Advanced","Avançado"), [
    ("egg_managed", L("Managed by the egg (read-only)","Gerenciado pelo egg (somente leitura)"), ["ServerName","ServerDescription","ServerPassword","AdminPassword","ServerPlayerMaxNum","CrossplayPlatforms","PublicIP","PublicPort","RCONEnabled","RCONPort"]),
    ("rates", L("Other rates","Outras taxas"), ["Difficulty","WorkSpeedRate","ItemWeightRate","EquipmentDurabilityDamageRate","ItemCorruptionMultiplier","MonsterFarmActionSpeedRate","FishingDifficultyRate"]),
    ("features", L("Gameplay features","Recursos de jogo"), ["EnablePredatorBossPal","bEnableFastTravel","bEnableFastTravelOnlyBaseCamp","bIsStartLocationSelectByMap","bBuildAreaLimit","bAllowEnemyCampSpawnNearBaseCamp","bEnableAimAssistPad","bEnableAimAssistKeyboard"]),
    ("building", L("Building","Construção"), ["MaxBuildingLimitNum","MaxBuildingLimitNumPerPlayer","bEnableBuildingPlayerUIdDisplay","BuildingNameDisplayCacheTTLSeconds"]),
    ("guilds", L("Bases and guilds","Bases e guildas"), ["BaseCampMaxNum","BaseCampMaxNumInGuild","bAutoResetGuildNoOnlinePlayers","AutoResetGuildTimeNoOnlinePlayers","GuildRejoinCooldownMinutes","AutoTransferMasterCheckIntervalSeconds","AutoTransferMasterThresholdDays","MaxGuildsPerFrame","bInvisibleOtherGuildBaseCampAreaFX"]),
    ("stats", L("Stat points","Pontos de atributo"), ["bAllowEnhanceStat_Health","bAllowEnhanceStat_Attack","bAllowEnhanceStat_Stamina","bAllowEnhanceStat_Weight","bAllowEnhanceStat_WorkSpeed"]),
    ("pvp", L("PvP","PvP"), ["bIsPvP","bEnablePlayerToPlayerDamage","bEnableFriendlyFire","bEnableDefenseOtherGuildPlayer","bCanPickupOtherGuildDeathPenaltyDrop","bDisplayPvPItemNumOnWorldMap_BaseCamp","bDisplayPvPItemNumOnWorldMap_Player","bAdditionalDropItemWhenPlayerKillingInPvPMode","AdditionalDropItemWhenPlayerKillingInPvPMode","AdditionalDropItemNumWhenPlayerKillingInPvPMode"]),
    ("respawn", L("Respawn and logout","Renascimento e saída"), ["BlockRespawnTime","RespawnPenaltyDurationThreshold","RespawnPenaltyTimeScale","bExistPlayerAfterLogout","bEnableNonLoginPenalty","bIsMultiplay","CoopPlayerMaxNum"]),
    ("randomizer", L("Pal randomizer","Aleatorizador de Pals"), ["RandomizerType","RandomizerSeed","bIsRandomizerPalLevelRandom"]),
    ("tech_voice", L("Technology and voice chat","Tecnologia e chat de voz"), ["DenyTechnologyList","bEnableVoiceChat","VoiceChatMaxVolumeDistance","VoiceChatZeroVolumeDistance"]),
    ("drops_perf", L("Drops, saves and performance","Itens, salvamentos e desempenho"), ["DropItemAliveMaxHours","DropItemMaxNum_UNKO","bActiveUNKO","PhysicsActiveDropItemMaxNum","AutoSaveSpan","bIsUseBackupSaveData","ServerReplicatePawnCullDistance","ItemContainerForceMarkDirtyInterval","PlayerDataPalStorageUpdateCheckTickInterval"]),
    ("server", L("Server options","Opções do servidor"), ["bAllowClientMod","bShowPlayerList","bIsShowJoinLeftMessage","ChatPostLimitPerMinute","bUseAuth","Region","BanListURL","LogFormatType","RESTAPIEnabled","RESTAPIPort"]),
 ]),
]

placed = [k for _,_,secs in LAYOUT for _,_,ks in secs for k in ks]
assert sorted(placed) == sorted(DEFAULTS), (set(DEFAULTS)-set(placed), set(placed)-set(DEFAULTS), len(placed))

tabs = []
for tid, tlabel, secs in LAYOUT:
    tab = {"id": tid, "label": tlabel}
    if tid == "advanced": tab["advanced"] = True
    tab["sections"] = []
    for sid, slabel, ks in secs:
        s = {"id": f"{tid}.{sid}"}
        if slabel: s["label"] = slabel
        if tid == "advanced" and sid not in ("egg_managed",):
            s["collapsible"] = True
        s["fields"] = [build_field(k) for k in ks]
        tab["sections"].append(s)
    tabs.append(tab)

def preset_vals(exp, cap, pda, pdd, coll, enemy, egg, dp, hard, lost, fish, ex, im):
    return {"ExpRate":exp,"PalCaptureRate":cap,"EnemyDropItemRate":enemy,"CollectionDropRate":coll,"PalEggDefaultHatchingTime":egg,
            "PlayerDamageRateAttack":pda,"PlayerDamageRateDefense":pdd,"PalDamageRateAttack":1,"PalDamageRateDefense":1,"PalSpawnNumRate":1,"bEnableInvaderEnemy":True,
            "PlayerStomachDecreaceRate":1,"PlayerStaminaDecreaceRate":1,"PlayerAutoHPRegeneRate":1,"PlayerAutoHpRegeneRateInSleep":1,
            "PalStomachDecreaceRate":1,"PalStaminaDecreaceRate":1,"PalAutoHPRegeneRate":1,"PalAutoHpRegeneRateInSleep":1,
            "DayTimeSpeedRate":1,"NightTimeSpeedRate":1,"CollectionObjectHpRate":1,"CollectionObjectRespawnSpeedRate":1,"BuildObjectHpRate":1,
            "BuildObjectDamageRate":1,"BuildObjectDeteriorationDamageRate":1,"BaseCampWorkerMaxNum":15,"SupplyDropSpan":180,
            "DeathPenalty":dp,"bHardcore":hard,"bPalLost":lost,"GuildPlayerMaxNum":20,"bAllowGlobalPalboxExport":ex,"bAllowGlobalPalboxImport":im,"DropItemMaxNum":3000,
            "FishingDifficultyRate":fish}

presets = [
 {"id":"casual","label":L("Casual","Casual"),"description":L("In-game Easy preset. Every option stays editable afterwards.","Preset Fácil do jogo. Todas as opções continuam editáveis depois."),"mode":"partial",
  "values":preset_vals(1.3,2,1.5,0.7,2,2,0.5,"None",False,False,0.8,True,True)},
 {"id":"normal","label":L("Normal","Normal"),"description":L("In-game Normal preset.","Preset Normal do jogo."),"isDefault":True,"mode":"partial",
  "values":preset_vals(1,1,1,1,1,1,1,"Item",False,False,1,True,True)},
 {"id":"hard","label":L("Hard","Difícil"),"description":L("In-game Hard preset.","Preset Difícil do jogo."),"mode":"partial",
  "values":preset_vals(0.8,0.8,0.5,1.5,0.5,0.5,2,"All",False,False,1,True,True)},
 {"id":"hardcore","label":L("Hardcore","Hardcore"),"description":L("In-game Hardcore preset: character deletion on death, Pal permadeath, Global Palbox locked.","Preset Hardcore do jogo: personagem apagado ao morrer, morte permanente de Pals, Palbox Global bloqueada."),"mode":"partial",
  "values":preset_vals(0.8,0.8,0.5,2,1,1,2,"All",True,True,1,False,False)},
]

doc = {
 "$schema": "./schema.v1.json",
 "schemaVersion": "1.0",
 "id": "palworld",
 "game": {"name": L("Palworld","Palworld"), "version": "1.0"},
 "match": {
   "eggNamePatterns": ["(?i)palworld"],
   "probeFiles": ["Pal/Saved/Config/LinuxServer/PalWorldSettings.ini","Pal/Saved/Config/WindowsServer/PalWorldSettings.ini","DefaultPalWorldSettings.ini"],
   "startupPatterns": ["PalServer(-Linux|-Win64)?-Shipping"]
 },
 "storage": [{
   "id": "palworld_ini",
   "adapter": "palworld_ini",
   "requiredPermissions": {"read": ["FileReadContent"], "write": ["FileReadContent","FileUpdate"]},
   "requiresOffline": True,
   "backup": {"enabled": True, "directory": ".game-world-settings-backups", "maxKeep": 10},
   "config": {"path": "Pal/Saved/Config/LinuxServer/PalWorldSettings.ini", "fallbackPaths": ["Pal/Saved/Config/WindowsServer/PalWorldSettings.ini"], "section": "/Script/Pal.PalGameWorldSettings", "wrapper": "OptionSettings"}
 }],
 "presets": presets,
 "tabs": tabs,
 "notes": [
   "Defaults taken from the 1.0 DefaultPalWorldSettings.ini (public gist, 2026-10-19) and palpedia.io option reference.",
   "Preset values from palworld.tools/world-settings (1.0 game files) cross-checked with palpedia.io; FishingDifficultyRate presets only from palpedia.io.",
   "managedByEnv lists the env var the egg's PalworldServerConfigParser maps to each key; the field is locked only when that variable exists in the server environment.",
   "PT-BR labels are translations, not verified against the PT-BR game client."
 ]
}
out = Path(__file__).resolve().parent.parent / "schemas" / "games" / "palworld.json"
out.parent.mkdir(parents=True, exist_ok=True)
out.write_text(json.dumps(doc, ensure_ascii=False, indent=2), encoding="utf-8")
print("written", out, len(DEFAULTS), "keys")
