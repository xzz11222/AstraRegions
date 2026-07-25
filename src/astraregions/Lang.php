<?php

declare(strict_types=1);

namespace astraregions;

use pocketmine\player\Player;
use pocketmine\utils\TextFormat as TF;
use function is_array;
use function is_string;
use function method_exists;
use function str_replace;
use function strtolower;
use function substr;

/**
 * Bilingual message catalogue (ru / en).
 *
 * The server-wide language comes from config.yml ("ru", "en" or "auto").
 * With "auto" every player gets messages in the language reported by their client,
 * falling back to the configured default when the locale is unknown.
 */
final class Lang{

	public const RU = "ru";
	public const EN = "en";

	/** @var array<string, array<string, string>> */
	private array $messages;

	private string $language;
	private string $fallback;

	/**
	 * @param array<string, mixed> $overrides Optional per-key overrides from config.yml.
	 */
	public function __construct(string $language, array $overrides = [], string $fallback = self::RU){
		$language = strtolower($language);
		$this->language = in_array($language, [self::RU, self::EN, "auto"], true) ? $language : self::RU;
		$this->fallback = in_array($fallback, [self::RU, self::EN], true) ? $fallback : self::RU;
		$this->messages = self::defaults();

		foreach($overrides as $lang => $pairs){
			if(!is_array($pairs) || !isset($this->messages[$lang])){
				continue;
			}
			foreach($pairs as $key => $value){
				if(is_string($value)){
					$this->messages[(string) $lang][(string) $key] = $value;
				}
			}
		}
	}

	public function configuredLanguage() : string{
		return $this->language;
	}

	/** Resolve the language to use for a specific player. */
	public function resolve(?Player $player) : string{
		if($this->language !== "auto"){
			return $this->language;
		}
		if($player === null){
			return $this->fallback;
		}
		$locale = $this->detectLocale($player);
		if($locale === ""){
			return $this->fallback;
		}
		$prefix = strtolower(substr($locale, 0, 2));
		return match($prefix){
			"ru", "uk", "be", "kk" => self::RU,
			default => self::EN,
		};
	}

	/**
	 * Client locale, e.g. "ru_RU". Guarded with method_exists so the plugin keeps
	 * working across the whole PocketMine-MP 5 API line.
	 */
	private function detectLocale(Player $player) : string{
		try{
			if(method_exists($player, "getLocale")){
				$locale = (string) $player->getLocale();
				if($locale !== ""){
					return $locale;
				}
			}
			if(method_exists($player, "getPlayerInfo")){
				$info = $player->getPlayerInfo();
				if(method_exists($info, "getLocale")){
					$locale = (string) $info->getLocale();
					if($locale !== ""){
						return $locale;
					}
				}
				if(method_exists($info, "getExtraData")){
					$extra = $info->getExtraData();
					if(is_array($extra)){
						$locale = (string) ($extra["LanguageCode"] ?? $extra["languageCode"] ?? "");
						if($locale !== ""){
							return $locale;
						}
					}
				}
			}
		}catch(\Throwable){
			// Any API drift simply falls back to the configured language.
		}
		return "";
	}

	/**
	 * @param array<string, string|int|float> $params
	 */
	public function get(string $key, array $params = [], ?Player $player = null) : string{
		$language = $this->resolve($player);
		$value = $this->messages[$language][$key]
			?? $this->messages[$this->fallback][$key]
			?? $this->messages[self::EN][$key]
			?? $key;
		foreach($params as $needle => $replacement){
			$value = str_replace("{" . $needle . "}", (string) $replacement, $value);
		}
		return $value;
	}

	/** Chat message with the plugin prefix. */
	public function prefixed(string $key, array $params = [], ?Player $player = null) : string{
		return $this->get("prefix", [], $player) . $this->get($key, $params, $player);
	}

	/**
	 * @return array<string, array<string, string>>
	 */
	public static function defaults() : array{
		return [
			self::RU => [
				"prefix" => TF::GOLD . "[Регионы] " . TF::RESET,
				"deny_prefix" => TF::RED . "[Регион] " . TF::WHITE,

				"only_in_game" => TF::RED . "Команда доступна только в игре.",
				"no_permission" => TF::RED . "Недостаточно прав.",
				"not_owner" => TF::RED . "Это не твой регион.",
				"region_not_found" => TF::RED . "Регион не найден: {region}",
				"name_required" => TF::RED . "Введи название региона.",
				"name_invalid" => TF::RED . "Название: 1-32 символа, буквы, цифры, _ или -",
				"name_taken" => TF::RED . "Регион с таким названием уже есть.",
				"need_both_points" => TF::RED . "Сначала установи обе точки (/rg pos1 и /rg pos2).",
				"points_diff_worlds" => TF::RED . "Точки в разных мирах: {world1} и {world2}.",
				"pos1_set" => TF::GREEN . "Точка 1: " . TF::WHITE . "{x}, {y}, {z} ({world})",
				"pos2_set" => TF::GREEN . "Точка 2: " . TF::WHITE . "{x}, {y}, {z} ({world})",
				"selection_cleared" => TF::GRAY . "Выделение сброшено.",
				"region_created" => TF::GREEN . "Регион '{region}' создан " . TF::GRAY . "({volume} блоков). /rg → Управление для флагов.",
				"region_deleted" => TF::GREEN . "Регион '{region}' удалён.",
				"limit_reached" => TF::RED . "Лимит регионов: {limit}. Удали старый, чтобы создать новый.",
				"too_big" => TF::RED . "Слишком большой регион: {volume} блоков, максимум {max}.",
				"overlap" => TF::RED . "Пересекается с регионом '{region}'.",
				"flags_saved" => TF::GREEN . "Флаги сохранены.",
				"flag_set" => TF::GREEN . "Флаг {flag} для {region} = {value}",
				"flag_all_set" => TF::GREEN . "Флаг {flag} = {value} для {count} регионов.",
				"flag_unknown" => TF::RED . "Неизвестный флаг. Доступные: " . TF::GRAY . "{flags}",
				"flag_value_invalid" => TF::RED . "Значение должно быть on/off (или allow/deny).",
				"member_added" => TF::GREEN . "{player} добавлен в участники.",
				"member_exists" => TF::GRAY . "{player} уже участник.",
				"member_removed" => TF::GREEN . "{player} удалён из участников.",
				"member_not_found" => TF::RED . "{player} не был участником.",
				"no_regions" => TF::GRAY . "Регионов нет.",
				"no_regions_here" => TF::GRAY . "Здесь нет регионов.",
				"regions_here" => TF::GOLD . "Регионы здесь: " . TF::WHITE . "{regions}",
				"region_list" => TF::GOLD . "Регионы ({count}): " . TF::WHITE . "{regions}",
				"reload_done" => TF::GREEN . "Регионы перечитаны с диска ({count}).",
				"usage_flag" => TF::RED . "Использование: /rg flag <регион> <флаг> <on|off>",
				"usage_flagall" => TF::RED . "Использование: /rg flagall <флаг> <on|off>",
				"usage_info" => TF::RED . "Использование: /rg info <регион>",
				"usage_delete" => TF::RED . "Использование: /rg delete <регион>",
				"usage_create" => TF::RED . "Использование: /rg create <название>",

				"info_header" => TF::GOLD . "─── Регион: " . TF::WHITE . "{region}" . TF::GOLD . " ───",
				"info_world" => TF::GRAY . "Мир: " . TF::WHITE . "{world}",
				"info_owner" => TF::GRAY . "Владелец: " . TF::WHITE . "{owner}",
				"info_pos1" => TF::GRAY . "Точка 1: " . TF::WHITE . "{x}, {y}, {z}",
				"info_pos2" => TF::GRAY . "Точка 2: " . TF::WHITE . "{x}, {y}, {z}",
				"info_volume" => TF::GRAY . "Объём: " . TF::WHITE . "{volume} блоков",
				"info_flags" => TF::GRAY . "Флаги: " . TF::WHITE . "{flags}",
				"info_members" => TF::GRAY . "Участники: " . TF::WHITE . "{members}",
				"value_none" => "(нет)",
				"value_on" => "ВКЛ",
				"value_off" => "ВЫКЛ",

				"help_header" => TF::GOLD . "─── AstraRegions ───",
				"help_menu" => TF::WHITE . "/rg" . TF::GRAY . " — открыть меню",
				"help_pos" => TF::WHITE . "/rg pos1 | /rg pos2" . TF::GRAY . " — точки выделения",
				"help_create" => TF::WHITE . "/rg create <имя>" . TF::GRAY . " — создать регион по выделению",
				"help_delete" => TF::WHITE . "/rg delete <имя>" . TF::GRAY . " — удалить регион",
				"help_here" => TF::WHITE . "/rg here" . TF::GRAY . " — какие регионы под ногами",
				"help_list" => TF::WHITE . "/rg list" . TF::GRAY . " — список регионов",
				"help_info" => TF::WHITE . "/rg info <имя>" . TF::GRAY . " — информация о регионе",
				"help_flag" => TF::WHITE . "/rg flag <имя> <флаг> <on|off>" . TF::GRAY . " — выставить флаг",
				"help_flagall" => TF::WHITE . "/rg flagall <флаг> <on|off>" . TF::GRAY . " — флаг на всех своих регионах",
				"help_reload" => TF::WHITE . "/rg reload" . TF::GRAY . " — перечитать regions.json",

				"ui_main_title" => "Регионы",
				"ui_main_content" => "Твоих регионов: §l{mine}§r\nВсего на сервере: §l{total}§r\nВыбери действие:",
				"ui_btn_pos1" => "§0§lУстановить точку 1§r\n§8по твоей позиции",
				"ui_btn_pos2" => "§0§lУстановить точку 2§r\n§8по твоей позиции",
				"ui_btn_create" => "§1§lСоздать регион",
				"ui_btn_list" => "§6§lСписок регионов",
				"ui_btn_manage" => "§5§lУправление регионом",
				"ui_btn_delete" => "§4§lУдалить регион",
				"ui_btn_clear" => "§8§lОчистить выделение",
				"ui_btn_back" => "§8§lНазад",
				"ui_btn_flags" => "§3§lФлаги",
				"ui_btn_members" => "§2§lУчастники",
				"ui_create_title" => "Создать регион",
				"ui_create_input" => "Название региона",
				"ui_create_placeholder" => "например: spawn",
				"ui_create_selection" => "Выделение: {from} → {to} ({world})",
				"ui_create_no_selection" => "Точки не установлены. Сначала /rg pos1 и /rg pos2.",
				"ui_manage_title" => "Регион: {region}",
				"ui_manage_content" => "Что настроить?",
				"ui_flags_title" => "Флаги: {region}",
				"ui_flags_hint" => "Регион: {region}\nВключи то, что надо ЗАПРЕТИТЬ для не-участников.",
				"ui_members_title" => "Участники: {region}",
				"ui_members_current" => "Сейчас: {members}",
				"ui_members_add" => "Добавить (ник)",
				"ui_members_remove" => "Удалить (ник)",
				"ui_members_placeholder" => "оставь пустым",
				"ui_list_title_info" => "Список регионов",
				"ui_list_title_manage" => "Выбери регион для настройки",
				"ui_list_title_delete" => "Выбери регион для удаления",
				"ui_list_empty" => "§8(нет регионов)",
				"ui_delete_title" => "Удалить регион?",
				"ui_delete_content" => "Точно удалить регион '{region}'?\nЭто действие нельзя отменить.",
				"ui_delete_yes" => "§4§lУдалить",
				"ui_delete_no" => "§8§lОтмена",

				"deny_break" => "Здесь нельзя ломать блоки.",
				"deny_place" => "Здесь нельзя ставить блоки.",
				"deny_interact" => "Здесь нельзя взаимодействовать.",
				"deny_pvp" => "PvP здесь запрещено.",
				"deny_pvp_mob" => "Здесь нельзя бить мобов.",
				"deny_chat" => "Здесь нельзя писать в чат.",
				"deny_item_drop" => "Здесь нельзя выбрасывать предметы.",
				"deny_tp" => "Сюда нельзя телепортироваться.",
				"deny_fly" => "Здесь полёт запрещён.",
				"deny_bow" => "Здесь нельзя стрелять из лука.",
				"deny_ender_pearl" => "Здесь нельзя бросать жемчуг Эндера.",
				"deny_enter" => "Сюда нельзя входить.",

				"flag.build" => "Постройка И ломание блоков",
				"flag.break" => "Только ломание блоков",
				"flag.place" => "Только постройка блоков",
				"flag.interact" => "Взаимодействие",
				"flag.use" => "Использование предметов",
				"flag.pvp" => "PvP",
				"flag.pvp-mob" => "Атака мобов",
				"flag.chat" => "Чат",
				"flag.item-drop" => "Выброс предметов",
				"flag.tp" => "Телепорт",
				"flag.fly" => "Полёт",
				"flag.bow" => "Лук",
				"flag.ender-pearl" => "Жемчуг Эндера",
				"flag.tnt" => "Взрывы TNT",
				"flag.falling-blocks" => "Падающие блоки",
				"flag.enter" => "Вход в регион",
				"flag.mob-spawn" => "Спавн мобов",
			],
			self::EN => [
				"prefix" => TF::GOLD . "[Regions] " . TF::RESET,
				"deny_prefix" => TF::RED . "[Region] " . TF::WHITE,

				"only_in_game" => TF::RED . "This command is only available in game.",
				"no_permission" => TF::RED . "You do not have permission.",
				"not_owner" => TF::RED . "This is not your region.",
				"region_not_found" => TF::RED . "Region not found: {region}",
				"name_required" => TF::RED . "Enter a region name.",
				"name_invalid" => TF::RED . "Name must be 1-32 characters: letters, digits, _ or -",
				"name_taken" => TF::RED . "A region with that name already exists.",
				"need_both_points" => TF::RED . "Set both points first (/rg pos1 and /rg pos2).",
				"points_diff_worlds" => TF::RED . "Points are in different worlds: {world1} and {world2}.",
				"pos1_set" => TF::GREEN . "Point 1: " . TF::WHITE . "{x}, {y}, {z} ({world})",
				"pos2_set" => TF::GREEN . "Point 2: " . TF::WHITE . "{x}, {y}, {z} ({world})",
				"selection_cleared" => TF::GRAY . "Selection cleared.",
				"region_created" => TF::GREEN . "Region '{region}' created " . TF::GRAY . "({volume} blocks). Use /rg → Manage for flags.",
				"region_deleted" => TF::GREEN . "Region '{region}' deleted.",
				"limit_reached" => TF::RED . "Region limit reached: {limit}. Delete an old one first.",
				"too_big" => TF::RED . "Region too big: {volume} blocks, maximum is {max}.",
				"overlap" => TF::RED . "Overlaps region '{region}'.",
				"flags_saved" => TF::GREEN . "Flags saved.",
				"flag_set" => TF::GREEN . "Flag {flag} for {region} = {value}",
				"flag_all_set" => TF::GREEN . "Flag {flag} = {value} for {count} regions.",
				"flag_unknown" => TF::RED . "Unknown flag. Available: " . TF::GRAY . "{flags}",
				"flag_value_invalid" => TF::RED . "Value must be on/off (or allow/deny).",
				"member_added" => TF::GREEN . "{player} added as a member.",
				"member_exists" => TF::GRAY . "{player} is already a member.",
				"member_removed" => TF::GREEN . "{player} removed from members.",
				"member_not_found" => TF::RED . "{player} was not a member.",
				"no_regions" => TF::GRAY . "No regions.",
				"no_regions_here" => TF::GRAY . "No regions here.",
				"regions_here" => TF::GOLD . "Regions here: " . TF::WHITE . "{regions}",
				"region_list" => TF::GOLD . "Regions ({count}): " . TF::WHITE . "{regions}",
				"reload_done" => TF::GREEN . "Regions reloaded from disk ({count}).",
				"usage_flag" => TF::RED . "Usage: /rg flag <region> <flag> <on|off>",
				"usage_flagall" => TF::RED . "Usage: /rg flagall <flag> <on|off>",
				"usage_info" => TF::RED . "Usage: /rg info <region>",
				"usage_delete" => TF::RED . "Usage: /rg delete <region>",
				"usage_create" => TF::RED . "Usage: /rg create <name>",

				"info_header" => TF::GOLD . "─── Region: " . TF::WHITE . "{region}" . TF::GOLD . " ───",
				"info_world" => TF::GRAY . "World: " . TF::WHITE . "{world}",
				"info_owner" => TF::GRAY . "Owner: " . TF::WHITE . "{owner}",
				"info_pos1" => TF::GRAY . "Point 1: " . TF::WHITE . "{x}, {y}, {z}",
				"info_pos2" => TF::GRAY . "Point 2: " . TF::WHITE . "{x}, {y}, {z}",
				"info_volume" => TF::GRAY . "Volume: " . TF::WHITE . "{volume} blocks",
				"info_flags" => TF::GRAY . "Flags: " . TF::WHITE . "{flags}",
				"info_members" => TF::GRAY . "Members: " . TF::WHITE . "{members}",
				"value_none" => "(none)",
				"value_on" => "ON",
				"value_off" => "OFF",

				"help_header" => TF::GOLD . "─── AstraRegions ───",
				"help_menu" => TF::WHITE . "/rg" . TF::GRAY . " — open the menu",
				"help_pos" => TF::WHITE . "/rg pos1 | /rg pos2" . TF::GRAY . " — selection points",
				"help_create" => TF::WHITE . "/rg create <name>" . TF::GRAY . " — create a region from the selection",
				"help_delete" => TF::WHITE . "/rg delete <name>" . TF::GRAY . " — delete a region",
				"help_here" => TF::WHITE . "/rg here" . TF::GRAY . " — regions under your feet",
				"help_list" => TF::WHITE . "/rg list" . TF::GRAY . " — list regions",
				"help_info" => TF::WHITE . "/rg info <name>" . TF::GRAY . " — region details",
				"help_flag" => TF::WHITE . "/rg flag <name> <flag> <on|off>" . TF::GRAY . " — set a flag",
				"help_flagall" => TF::WHITE . "/rg flagall <flag> <on|off>" . TF::GRAY . " — set a flag on all your regions",
				"help_reload" => TF::WHITE . "/rg reload" . TF::GRAY . " — reload regions.json",

				"ui_main_title" => "Regions",
				"ui_main_content" => "Your regions: §l{mine}§r\nTotal on the server: §l{total}§r\nPick an action:",
				"ui_btn_pos1" => "§0§lSet point 1§r\n§8at your position",
				"ui_btn_pos2" => "§0§lSet point 2§r\n§8at your position",
				"ui_btn_create" => "§1§lCreate region",
				"ui_btn_list" => "§6§lRegion list",
				"ui_btn_manage" => "§5§lManage region",
				"ui_btn_delete" => "§4§lDelete region",
				"ui_btn_clear" => "§8§lClear selection",
				"ui_btn_back" => "§8§lBack",
				"ui_btn_flags" => "§3§lFlags",
				"ui_btn_members" => "§2§lMembers",
				"ui_create_title" => "Create region",
				"ui_create_input" => "Region name",
				"ui_create_placeholder" => "e.g. spawn",
				"ui_create_selection" => "Selection: {from} → {to} ({world})",
				"ui_create_no_selection" => "No points set. Use /rg pos1 and /rg pos2 first.",
				"ui_manage_title" => "Region: {region}",
				"ui_manage_content" => "What do you want to configure?",
				"ui_flags_title" => "Flags: {region}",
				"ui_flags_hint" => "Region: {region}\nEnable what should be DENIED for non-members.",
				"ui_members_title" => "Members: {region}",
				"ui_members_current" => "Current: {members}",
				"ui_members_add" => "Add (nickname)",
				"ui_members_remove" => "Remove (nickname)",
				"ui_members_placeholder" => "leave empty",
				"ui_list_title_info" => "Region list",
				"ui_list_title_manage" => "Pick a region to configure",
				"ui_list_title_delete" => "Pick a region to delete",
				"ui_list_empty" => "§8(no regions)",
				"ui_delete_title" => "Delete region?",
				"ui_delete_content" => "Really delete region '{region}'?\nThis cannot be undone.",
				"ui_delete_yes" => "§4§lDelete",
				"ui_delete_no" => "§8§lCancel",

				"deny_break" => "You cannot break blocks here.",
				"deny_place" => "You cannot place blocks here.",
				"deny_interact" => "You cannot interact here.",
				"deny_pvp" => "PvP is disabled here.",
				"deny_pvp_mob" => "You cannot attack mobs here.",
				"deny_chat" => "You cannot chat here.",
				"deny_item_drop" => "You cannot drop items here.",
				"deny_tp" => "You cannot teleport here.",
				"deny_fly" => "Flying is disabled here.",
				"deny_bow" => "You cannot shoot a bow here.",
				"deny_ender_pearl" => "You cannot throw ender pearls here.",
				"deny_enter" => "You cannot enter this region.",

				"flag.build" => "Place AND break blocks",
				"flag.break" => "Break blocks only",
				"flag.place" => "Place blocks only",
				"flag.interact" => "Interaction",
				"flag.use" => "Item usage",
				"flag.pvp" => "PvP",
				"flag.pvp-mob" => "Attacking mobs",
				"flag.chat" => "Chat",
				"flag.item-drop" => "Dropping items",
				"flag.tp" => "Teleport",
				"flag.fly" => "Flight",
				"flag.bow" => "Bow",
				"flag.ender-pearl" => "Ender pearl",
				"flag.tnt" => "TNT explosions",
				"flag.falling-blocks" => "Falling blocks",
				"flag.enter" => "Entering the region",
				"flag.mob-spawn" => "Mob spawning",
			],
		];
	}
}
