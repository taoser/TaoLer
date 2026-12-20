<?php

namespace app\common\decorator;

class Media extends ArticleProcessorDecorator {
    
    public function process($data) {
		$data = parent::process($data);
		
		$data['media'] = [
			'images' => [],
			'videos' => [],
			'audios' => []
		];
		
		// html解析媒体
		$media = get_all_media($data['content']);

		if(!empty($media['image'])) {
			$data['media']['images'] = $media['image'];
			$data['has_image'] = count($media['image']);
			$data['thumb'] = $media['image'][0];
		}
		
		if(!empty($media['video'])) {
			$data['media']['videos'] = $media['video'];
			$data['has_video'] = count($media['video']);
		}
		if(!empty($media['audio'])) {
			$data['media']['audios'] = $media['audio'];
			$data['has_audio'] = count($media['audio']);
		}

		return $data;
    }

}