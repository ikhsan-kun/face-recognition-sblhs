from flask import Flask, request, jsonify
import base64
import tempfile
import os
import logging

app = Flask(__name__)
logging.basicConfig(level=logging.INFO)

try:
    from deepface import DeepFace
    DEEPFACE_AVAILABLE = True
    logging.info("DeepFace loaded successfully")
except ImportError:
    DEEPFACE_AVAILABLE = False
    logging.warning("DeepFace not available.")

def save_base64_image(b64_string: str) -> str:
    if ',' in b64_string:
        b64_string = b64_string.split(',')[1]
    image_data = base64.b64decode(b64_string)
    tmp = tempfile.NamedTemporaryFile(suffix='.jpg', delete=False)
    tmp.write(image_data)
    tmp.close()
    return tmp.name


@app.route('/health', methods=['GET'])
def health():
    return jsonify({
        'status': 'online',
        'deepface_available': DEEPFACE_AVAILABLE,
    })


@app.route('/detect', methods=['POST'])
def detect_face():
    if not DEEPFACE_AVAILABLE:
        return jsonify({'success': False, 'message': 'DeepFace not installed'}), 503

    data = request.get_json()
    if not data or 'image' not in data:
        return jsonify({'success': False, 'message': 'Missing image field'}), 400

    tmp_path = None
    try:
        tmp_path = save_base64_image(data['image'])
        faces = DeepFace.extract_faces(tmp_path, detector_backend='opencv', enforce_detection=False)
        return jsonify({
            'success': True,
            'detected': len(faces) > 0,
            'face_count': len(faces),
        })
    except Exception as e:
        logging.error(f"Face detection error: {e}")
        return jsonify({'success': False, 'message': str(e)}), 500
    finally:
        if tmp_path and os.path.exists(tmp_path):
            os.unlink(tmp_path)


@app.route('/represent', methods=['POST'])
def represent_face():
    if not DEEPFACE_AVAILABLE:
        return jsonify({'success': False, 'message': 'DeepFace not installed'}), 503

    data = request.get_json()
    if not data or 'image' not in data:
        return jsonify({'success': False, 'message': 'Missing image field'}), 400

    tmp_path = None
    try:
        tmp_path = save_base64_image(data['image'])
        model_name = data.get('model', 'VGG-Face')
        result = DeepFace.represent(tmp_path, model_name=model_name, enforce_detection=True)
        return jsonify({
            'success': True,
            'embedding': result[0]['embedding'] if result else None,
            'facial_area': result[0].get('facial_area') if result else None,
        })
    except Exception as e:
        logging.error(f"Face representation error: {e}")
        return jsonify({'success': False, 'detected': False, 'message': str(e)}), 500
    finally:
        if tmp_path and os.path.exists(tmp_path):
            os.unlink(tmp_path)


@app.route('/verify', methods=['POST'])
def verify_face():
    if not DEEPFACE_AVAILABLE:
        return jsonify({'success': False, 'message': 'DeepFace not installed'}), 503

    data = request.get_json()
    if not data or 'image1' not in data or 'image2' not in data:
        return jsonify({'success': False, 'message': 'Missing image1 or image2 field'}), 400

    tmp1 = None
    tmp2 = None
    try:
        tmp1 = save_base64_image(data['image1'])
        tmp2 = save_base64_image(data['image2'])
        model_name = data.get('model', 'VGG-Face')
        distance_metric = data.get('distance_metric', 'cosine')
        detector_backend = data.get('detector', 'opencv')

        result = DeepFace.verify(
            img1_path=tmp1,
            img2_path=tmp2,
            model_name=model_name,
            distance_metric=distance_metric,
            detector_backend=detector_backend,
            enforce_detection=False,
        )

        return jsonify({
            'success': True,
            'verified': result['verified'],
            'distance': result['distance'],
            'threshold': result['threshold'],
            'model': model_name,
        })
    except Exception as e:
        logging.error(f"Face verification error: {e}")
        return jsonify({
            'success': False,
            'verified': False,
            'message': str(e),
        }), 500
    finally:
        for tmp in [tmp1, tmp2]:
            if tmp and os.path.exists(tmp):
                os.unlink(tmp)


if __name__ == '__main__':
    port = int(os.environ.get('PORT', 5000))
    debug = os.environ.get('DEBUG', 'false').lower() == 'true'
    logging.info(f"Starting DeepFace service on port {port}")
    app.run(host='0.0.0.0', port=port, debug=debug)
