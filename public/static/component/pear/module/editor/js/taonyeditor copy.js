
layui.define(function(exports){
    var $ = layui.jquery
    ,layer = layui.layer
    ,device = layui.device();

    //阻止IE7以下访问
    if(device.ie && device.ie < 8){
        layer.alert('如果您非得使用 IE 浏览器访问社区，那么请使用 IE8+');
    }

    var t = {
        // 编辑器
        render: function(options) {
            var selector = options.selector;
            var uploadUrl = options.uploadUrl;
            var IMG_Prepend_Url = options.imagePrependUrl;

            let UPLOAD_IMAGE = uploadUrl + '?type=image';
            let UPLOAD_MEDIA = uploadUrl + '?type=video';
            let UPLOAD_FILE = uploadUrl + 'type=file';

            tinymce.init({
                selector: selector,
                license_key: 'gpl',
                language:'zh-Hans',
                // 【autoresize 核心高度限制】
                min_height: 600, // 编辑器最小高度（内容清空时不会比这个更小）
                max_height: 750, // 编辑器最大高度，超过后内部出现滚动条，不再继续撑开

                // autoresize 附加配置（可选优化）
                autoresize_bottom_margin: 20,    // 内容底部预留边距
                autoresize_overflow_padding: 10, // 溢出内边距

                plugins: [
                    'lists',
                    'advlist',
                    'autolink',
                    'anchor',
                    'autosave',
                    'visualblocks',
                    'code',
                    'charmap',
                    'codesample',
                    'directionality',
                    'emoticons',
                    'image',
                    'insertdatetime',
                    'link',
                    'table',
                    'media',
                    'pagebreak',
                    'wordcount',
                    'preview',
                    'axupimgs',
                    'nonbreaking',
                    'searchreplace',
                    'bdmap',
                    'dlink',
                    'dhtml',
                    'formatpainter',
                    'autoresize'
                ],
                toolbar: "undo redo bold forecolor fontsize | alignleft aligncenter bullist numlist | emoticons image media dhtml | link dlink blockquote codesample | styles searchreplace preview code",
                // 菜单栏配置，不需要则写 menubar: false
                // menubar: 'file edit view insert format tools table help',
                 menubar: false,

                // 粘贴过滤，清除word多余样式
                paste_as_text: false,
                paste_remove_styles: true,
                paste_remove_styles_if_webkit: true,
                paste_strip_class_attributes: 'all',

                // 禁用品牌水印（6.x GPL可以关闭）
                branding: false,

                icons_url: '/static/addons/taonyeditor/js/iconfont.js', // load icon pack
                autosave_prefix: "editor-autosave-{path}{query}-{id}-",
                autosave_restore_when_empty: false,

                //图片上传
                relative_urls: false,
                convert_urls: false,
                image_dimensions: false,
                image_prepend_url: IMG_Prepend_Url,
                //images_upload_url: UPLOAD_IMAGE,
                //images_upload_base_path: '/storage',
                //images_file_types:'jpeg,jpg,jpe,jif,png,gif,bmp,webp',
                //images_upload_handler: '',

                file_picker_types: 'file image media',
                file_picker_callback: file_picker_callback,

                codesample_languages: [
                    {text: 'HTML/XML', value: 'markup'},
                    {text: 'JavaScript', value: 'javascript'},
                    {text: 'CSS', value: 'css'},
                    {text: 'PHP', value: 'php'},
                    {text: 'Ruby', value: 'ruby'},
                    {text: 'Python', value: 'python'},
                    {text: 'Java', value: 'java'},
                    {text: 'C', value: 'c'},
                    {text: 'C#', value: 'csharp'},
                    {text: 'C++', value: 'cpp'}
                ],

                // 编辑区内容样式
                content_style: `
                    body { font-family: "Microsoft YaHei",sans-serif; font-size:14px; line-height:1.7; }
                    img { max-width:100%; height:auto; }
                    table { border-collapse:collapse; width:100%; }
                    td,th { border:1px solid #ccc; padding:4px 8px; }
                `,
                font_size_formats: '10px 12px 14px 16px 18px 24px 36px 48px 56px 72px',
                font_formats: '微软雅黑=Microsoft YaHei,Helvetica Neue,PingFang SC,sans-serif;苹果苹方=PingFang SC,Microsoft YaHei,sans-serif;宋体=simsun,serif;仿宋体=FangSong,serif;黑体=SimHei,sans-serif;Arial=arial,helvetica,sans-serif;Arial Black=arial black,avant garde;Book Antiqua=book antiqua,palatino;',
                default_link_target: "_blank",
                link_assume_external_targets:true,

                //移动端
                mobile: {
                    menubar: false,
                    plugins: 'autosave lists link autolink image media',
                    toolbar: 'emoticons undo bold link styles image media'
                },
                // 同步
                setup: function(editor){
                    editor.on('change',function(){ editor.save(); });
                }
            })

            // 文件上传
            function file_picker_callback(callback, value, meta) {
                //文件分类
                var filetype = '.pdf, .txt, .zip, .rar, .7z, .doc, .docx, .xls, .xlsx, .ppt, .pptx, .mp3, .mp4, .jpg, .jpeg, .png, .gif';
                //后端接收上传文件的地址
                var upurl = uploadUrl;
                //为不同插件指定文件类型及后端地址
                if(meta.filetype === 'image') {
                    filetype = '.jpg, .jpeg, .png, .gif';
                    upurl = UPLOAD_IMAGE;
                } else if(meta.filetype === 'media') {
                    filetype = '.mp3, .mp4';
                    upurl = UPLOAD_MEDIA;
                } else if(meta.filetype === 'zip'){
                    filetype = '.zip, .rar, .7z';
                    upurl = UPLOAD_FILE;
                }
                //模拟出一个input用于添加本地文件
                var input = document.createElement('input');

                input.setAttribute('type', 'file');
                input.setAttribute('accept', filetype);
                input.click();
                input.onchange = function() {
                    // 获取文件
                    var file = this.files[0];

                    if(meta.filetype === 'image') {
                        var name = file.name;
                        imageCompress(file, {quality: 0.6}, function(res){
                            var file = convertBase64UrlTo(res, name);
                            var xhr, formData;
                            xhr = new XMLHttpRequest();
                            xhr.withCredentials = false;
                            xhr.open('POST', upurl);
                            var loadIndex = layer.load(2);
                            xhr.onload = function() {
                                layer.close(loadIndex)
                                var json;
                                if (xhr.status !== 200) {
                                    //failure('HTTP Error: ' + xhr.status);
                                    layer.alert(xhr.status,{shift: 6});
                                    return;
                                }
                                json = JSON.parse(xhr.responseText);
                                if (!json || typeof json.location != 'string') {
                                    //failure('Invalid JSON: ' + xhr.responseText);
                                    console.log(json.msg)
                                    layer.alert(json.msg,{shift: 6});
                                    return;
                                }
        
                                //回调地址
                                callback(json.location);
                            };
                            formData = new FormData();
                            formData.append('file', file, file.name );
                            xhr.send(formData);
                        })
                    } else {
                        var xhr, formData;
                        xhr = new XMLHttpRequest();
                        xhr.withCredentials = false;
                        xhr.open('POST', upurl);
                        var loadIndex = layer.load(2);
                        xhr.onload = function() {
                            layer.close(loadIndex)
                            var json;
                            if (xhr.status !== 200) {
                                //failure('HTTP Error: ' + xhr.status);
                                layer.alert(xhr.status,{shift: 6});
                                return;
                            }
                            json = JSON.parse(xhr.responseText);
                            if (!json || typeof json.location != 'string') {
                                //failure('Invalid JSON: ' + xhr.responseText);
                                layer.alert(json.msg,{shift: 6});
                                return;
                            }
    
                            //回调地址
                            callback(json.location);
                        };
                        formData = new FormData();
                        formData.append('file', file, file.name );
                        xhr.send(formData);
                    }

                };
            }

            /**
             * 读取文件
             * @param {file or Blob} file 上传文件
             * @param {object} config 压缩配置 可配置压缩长宽、质量等
             * @param {function} callback
             */
            function imageCompress(file, config, callback){
                var ready = new FileReader();
                ready.readAsDataURL(file);

                ready.onload=function(){
                    canvasDataURL(this.result, config, callback)
                }
            }

            function canvasDataURL(path, config, callback){
                var img = new Image();
                img.src = path;
        
                img.onload = function(){
                    var that = this, quality = 0.7;
                    var w = that.width, h = that.height, scale = w / h;
                    w = config.width || w;
                    h = config.height || (w / scale);

                    // 设置最大尺寸限制，将所有图片都压缩到小于1m
                    //const maxWidth = 2560, maxHeight = 1600;
                    // 等比例计算超过最大限制时缩放后的图片尺寸
                    // if (w > maxWidth || h > maxHeight) {
                    //     if (w / h > 1) {
                    //         // 宽图片
                    //         w = maxWidth;
                    //         h = Math.round(maxWidth * (h / w));
                    //     } else {
                    //         // 高图片
                    //         h = maxHeight;
                    //         w = Math.round(maxHeight * (w / h));
                    //     }
                    // }
        
                    //生成canvas
                    var canvas = document.createElement('canvas');
                    var ctx = canvas.getContext('2d');
                    var anw = document.createAttribute("width");
                    anw.nodeValue = w;
                    var anh = document.createAttribute("height");
                    anh.nodeValue = h;
                    canvas.setAttributeNode(anw);
                    canvas.setAttributeNode(anh);
                    ctx.drawImage(that, 0, 0, w, h);
        
                    if(config.quality && config.quality <= 1 && config.quality > 0){
                        quality = config.quality;
                    }
                    callback(canvas.toDataURL('image/jpeg', quality));
                }
            }

            /**
             * 将图片 base64 转为 File 对象或者 Blob
             * @param {*} urlData 图片 base64
             * @param {*} filename 图片名 没有图片名将转为 Blob
             */
            function convertBase64UrlTo(urlData, filename = null){
                var base64Arr = urlData.split(','), mime = base64Arr[0].match(/:(.*?);/)[1],
                    bstr = atob(base64Arr[1]), n = bstr.length, u8arr = new Uint8Array(n);
                while(n--){
                    u8arr[n] = bstr.charCodeAt(n);
                }

                return filename ? new File([u8arr], filename, {type:mime}) : new Blob([u8arr], {type:mime});
            }
        }

        // 兼容老版本编辑器解析
    }

    exports('editor', t);
  });
  
  
  