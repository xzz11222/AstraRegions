<?php

declare(strict_types=1);

namespace astraregions\forms;

use astraregions\Main;
use pocketmine\form\Form;
use pocketmine\player\Player;
use pocketmine\utils\TextFormat as TF;
use function count;

/**
 * Generic region list. Used for info, manage and delete actions.
 *
 * Non-admins only see regions they own or are a member of.
 *
 * @phpstan-type Action 'info'|'manage'|'delete'
 */
final class RegionListForm implements Form{

	/** @var string[] Region names in button order, frozen when the form is built. */
	private array $names = [];

	private string $playerName;

	/**
	 * @phpstan-param Action $action
	 */
	public function __construct(private Main $main, private string $action, Player $player){
		$this->playerName = $player->getName();
		foreach($this->main->visibleRegions($player) as $region){
			$this->names[] = $region->name;
		}
	}

	private function player() : ?Player{
		$player = $this->main->getServer()->getPlayerExact($this->playerName);
		return $player instanceof Player ? $player : null;
	}

	public function jsonSerialize() : array{
		$player = $this->player();
		$regions = $this->main->regions();
		$buttons = [];
		foreach($this->names as $name){
			$region = $regions->get($name);
			if($region === null){
				continue;
			}
			$buttons[] = ["text" => TF::BLACK . $region->name . "\n" . TF::DARK_GRAY . $region->world];
		}
		if(count($buttons) === 0){
			$buttons[] = ["text" => $this->main->text($player, "ui_list_empty")];
		}
		$title = match($this->action){
			"manage" => $this->main->text($player, "ui_list_title_manage"),
			"delete" => $this->main->text($player, "ui_list_title_delete"),
			default => $this->main->text($player, "ui_list_title_info"),
		};
		return [
			"type" => "form",
			"title" => $title,
			"content" => "",
			"buttons" => $buttons,
		];
	}

	public function handleResponse(Player $player, $data) : void{
		if($data === null){
			return;
		}
		$index = (int) $data;
		if(!isset($this->names[$index])){
			return;
		}
		$region = $this->main->regions()->get($this->names[$index]);
		if($region === null){
			$this->main->send($player, "region_not_found", ["region" => $this->names[$index]]);
			return;
		}

		switch($this->action){
			case "manage":
				if(!$this->main->canModify($player, $region)){
					$this->main->send($player, "not_owner");
					return;
				}
				$player->sendForm(new ManageForm($this->main, $region->name));
				break;
			case "delete":
				if(!$this->main->canModify($player, $region)){
					$this->main->send($player, "not_owner");
					return;
				}
				$player->sendForm(new ConfirmDeleteForm($this->main, $region->name));
				break;
			default:
				$player->sendMessage($this->main->describe($player, $region));
				break;
		}
	}
}
